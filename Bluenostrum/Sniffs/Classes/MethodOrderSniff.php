<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Classes;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

use function array_last;
use function assert;
use function count;
use function implode;
use function in_array;
use function is_int;
use function is_string;
use function sprintf;
use function strtolower;
use function usort;

use const T_ABSTRACT;
use const T_ATTRIBUTE_END;
use const T_CLASS;
use const T_DOC_COMMENT_CLOSE_TAG;
use const T_ENUM;
use const T_FINAL;
use const T_FUNCTION;
use const T_PRIVATE;
use const T_PROTECTED;
use const T_PUBLIC;
use const T_SEMICOLON;
use const T_STATIC;
use const T_WHITESPACE;

/**
 * Enforces method ordering within classes and enums.
 *
 * Expected order:
 *   1. Constructor (__construct)
 *   2. All other methods in alphabetical order
 *
 * This sniff includes an auto-fixer that reorders all methods
 * in a single pass.
 *
 * @psalm-type MethodInfo = array{
 *     funcPtr: int,
 *     name: string,
 *     isConstructor: bool,
 *     blockEnd: int,
 *     contentStart: int,
 * }
 * @phpstan-type MethodInfo = array{
 *     funcPtr: int,
 *     name: string,
 *     isConstructor: bool,
 *     blockEnd: int,
 *     contentStart: int,
 * }
 */
final class MethodOrderSniff implements Sniff
{
    public const string CODE_INCORRECT_ORDER = 'IncorrectMethodOrder';

    private const array MODIFIER_CODES = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT];

    /**
     * @param array<int, array<string, mixed>> $tokens
     *
     * @return MethodInfo
     */
    private function buildMethodInfo(File $phpcsFile, array $tokens, int $funcPtr, string $name): array
    {
        $contentStart = $phpcsFile->findFirstOnLine([], $this->findBlockStart($tokens, $funcPtr), true);
        assert(is_int($contentStart));

        return [
            'funcPtr'       => $funcPtr,
            'name'          => $name,
            'isConstructor' => $name === '__construct',
            'blockEnd'      => $this->findBlockEnd($tokens, $funcPtr),
            'contentStart'  => $contentStart,
        ];
    }

    /**
     * @param list<MethodInfo> $methods
     *
     * @return list<MethodInfo>
     */
    private function computeExpectedOrder(array $methods): array
    {
        $sorted = $methods;

        usort(
            $sorted,
            /**
             * @param MethodInfo $a
             * @param MethodInfo $b
             */
            static fn (array $a, array $b): int => [! $a['isConstructor'], strtolower($a['name'])]
                <=> [! $b['isConstructor'], strtolower($b['name'])],
        );

        return $sorted;
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function findBlockEnd(array $tokens, int $funcPtr): int
    {
        $closer = $tokens[$funcPtr]['scope_closer'] ?? null;

        if ($closer !== null) {
            assert(is_int($closer));

            return $closer;
        }

        $parenCloser = $tokens[$funcPtr]['parenthesis_closer'];
        assert(is_int($parenCloser));

        $ptr = $parenCloser;

        while (($tokens[$ptr] ?? null) !== null && $tokens[$ptr]['code'] !== T_SEMICOLON) {
            ++$ptr;
        }

        return $ptr;
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function findBlockStart(array $tokens, int $funcPtr): int
    {
        $ptr  = $funcPtr;
        $prev = $this->previousNonWhitespace($tokens, $ptr);

        while (in_array($tokens[$prev]['code'], self::MODIFIER_CODES, true)) {
            $ptr  = $prev;
            $prev = $this->previousNonWhitespace($tokens, $ptr);
        }

        $ptr = $this->skipLeadingAttributes($tokens, $ptr);

        return $this->skipLeadingDocblock($tokens, $ptr);
    }

    /**
     * @param list<MethodInfo> $actual
     * @param list<MethodInfo> $expected
     */
    private function fixOrder(File $phpcsFile, array $actual, array $expected): void
    {
        /** @var array<int, array<string, mixed>> $tokens */
        $tokens = $phpcsFile->getTokens();
        $fixer  = $phpcsFile->fixer;

        $regionStart = $actual[0]['contentStart'];

        /** @psalm-var MethodInfo $lastMethod */
        $lastMethod = array_last($actual);

        $regionEnd = $lastMethod['blockEnd'];

        $blocks = [];

        foreach ($expected as $method) {
            $blocks[] = $this->getTokenContent($tokens, $method['contentStart'], $method['blockEnd']);
        }

        $eol        = $phpcsFile->eolChar;
        $newContent = implode($eol . $eol, $blocks);

        $fixer->beginChangeset();

        $fixer->replaceToken($regionStart, $newContent);

        for ($i = $regionStart + 1; $i <= $regionEnd; ++$i) {
            $fixer->replaceToken($i, '');
        }

        $fixer->endChangeset();
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function getTokenContent(array $tokens, int $start, int $end): string
    {
        $content = '';

        for ($i = $start; $i <= $end; ++$i) {
            $tokenContent = $tokens[$i]['content'];
            assert(is_string($tokenContent));

            $content .= $tokenContent;
        }

        return $content;
    }

    /**
     * Returns the closest token before the given one that is not whitespace.
     *
     * @param array<int, array<string, mixed>> $tokens
     */
    private function previousNonWhitespace(array $tokens, int $ptr): int
    {
        do {
            --$ptr;
        } while ($tokens[$ptr]['code'] === T_WHITESPACE);

        return $ptr;
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): void
    {
        /** @var array<int, array<string, mixed>> $tokens */
        $tokens = $phpcsFile->getTokens();

        if (($tokens[$stackPtr]['scope_opener'] ?? null) === null) {
            return;
        }

        $classOpener = $tokens[$stackPtr]['scope_opener'];
        $classCloser = $tokens[$stackPtr]['scope_closer'];
        $classLevel  = $tokens[$stackPtr]['level'];

        assert(is_int($classOpener));
        assert(is_int($classCloser));
        assert(is_int($classLevel));

        $methods = [];
        $ptr     = $classOpener;

        while (($ptr = $phpcsFile->findNext(T_FUNCTION, $ptr + 1, $classCloser)) !== false) {
            if ($tokens[$ptr]['level'] !== $classLevel + 1) {
                continue;
            }

            $name = $phpcsFile->getDeclarationName($ptr);

            if ($name === '') {
                continue;
            }

            $methods[] = $this->buildMethodInfo($phpcsFile, $tokens, $ptr, $name);
        }

        $expected = $this->computeExpectedOrder($methods);

        $isCorrect = true;

        for ($i = 0, $count = count($methods); $i < $count; ++$i) {
            if ($methods[$i]['funcPtr'] !== $expected[$i]['funcPtr']) {
                $isCorrect = false;

                break;
            }
        }

        if ($isCorrect) {
            return;
        }

        $fix = $phpcsFile->addFixableError(
            sprintf(
                'Method "%s()" is out of order. Expected "%s()" at this position.',
                $methods[$i]['name'],
                $expected[$i]['name'],
            ),
            $methods[$i]['funcPtr'],
            self::CODE_INCORRECT_ORDER,
        );

        if (! $fix) {
            return;
        }

        $this->fixOrder($phpcsFile, $methods, $expected);
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_CLASS, T_ENUM];
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function skipLeadingAttributes(array $tokens, int $ptr): int
    {
        $check = $this->previousNonWhitespace($tokens, $ptr);

        while ($tokens[$check]['code'] === T_ATTRIBUTE_END) {
            $opener = $tokens[$check]['attribute_opener'];
            assert(is_int($opener));

            $ptr   = $opener;
            $check = $this->previousNonWhitespace($tokens, $ptr);
        }

        return $ptr;
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function skipLeadingDocblock(array $tokens, int $ptr): int
    {
        $check = $this->previousNonWhitespace($tokens, $ptr);

        if ($tokens[$check]['code'] === T_DOC_COMMENT_CLOSE_TAG) {
            $opener = $tokens[$check]['comment_opener'];
            assert(is_int($opener));

            return $opener;
        }

        return $ptr;
    }
}
