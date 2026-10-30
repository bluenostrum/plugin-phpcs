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
 *     blockStart: int,
 *     blockEnd: int,
 *     contentStart: int,
 * }
 * @phpstan-type MethodInfo = array{
 *     funcPtr: int,
 *     name: string,
 *     isConstructor: bool,
 *     blockStart: int,
 *     blockEnd: int,
 *     contentStart: int,
 * }
 */
final class MethodOrderSniff implements Sniff
{
    public const string CODE_INCORRECT_ORDER = 'IncorrectMethodOrder';

    /**
     * @param array<int, array<string, mixed>> $tokens
     *
     * @return MethodInfo
     */
    private function buildMethodInfo(array $tokens, int $funcPtr, string $name): array
    {
        /** @var array{has_body: bool} $props */
        $props    = [
            'has_body' => ($tokens[$funcPtr]['scope_closer'] ?? null) !== null,
        ];
        $blockEnd = $this->findBlockEnd($tokens, $funcPtr, $props);

        return [
            'funcPtr'       => $funcPtr,
            'name'          => $name,
            'isConstructor' => $name === '__construct',
            'blockStart'    => $this->findBlockStart($tokens, $funcPtr),
            'blockEnd'      => $blockEnd,
            'contentStart'  => $this->findContentStart(
                $tokens,
                $this->findBlockStart($tokens, $funcPtr),
            ),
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
            static function (array $a, array $b): int {
                if ($a['isConstructor']) {
                    return -1;
                }

                if ($b['isConstructor']) {
                    return 1;
                }

                return strtolower($a['name']) <=> strtolower($b['name']);
            },
        );

        return $sorted;
    }

    /**
     * @param array<int, array<string, mixed>> $tokens
     * @param array{has_body: bool}            $props
     */
    private function findBlockEnd(array $tokens, int $funcPtr, array $props): int
    {
        if ($props['has_body']) {
            $closer = $tokens[$funcPtr]['scope_closer'];
            assert(is_int($closer));

            return $closer;
        }

        $parenCloser = $tokens[$funcPtr]['parenthesis_closer'];
        assert(is_int($parenCloser));

        $ptr = $parenCloser + 1;

        while (($tokens[$ptr] ?? null) !== null && $tokens[$ptr]['code'] !== T_SEMICOLON) {
            ++$ptr;
        }

        return $ptr;
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function findBlockStart(array $tokens, int $funcPtr): int
    {
        $ptr           = $funcPtr;
        $modifierCodes = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT];

        while ($ptr > 0) {
            $prev = $this->skipBackwardsOverWhitespace($tokens, $ptr - 1);

            if (! in_array($tokens[$prev]['code'], $modifierCodes, true)) {
                break;
            }

            $ptr = $prev;
        }

        $ptr = $this->skipLeadingAttributes($tokens, $ptr);

        return $this->skipLeadingDocblock($tokens, $ptr);
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function findContentStart(array $tokens, int $blockStart): int
    {
        $line = $tokens[$blockStart]['line'];
        assert(is_int($line));

        $ptr = $blockStart;

        while ($ptr > 0 && $tokens[$ptr - 1]['line'] === $line) {
            --$ptr;
        }

        return $ptr;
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

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): int
    {
        /** @var array<int, array<string, mixed>> $tokens */
        $tokens = $phpcsFile->getTokens();

        if (($tokens[$stackPtr]['scope_opener'] ?? null) === null) {
            return $stackPtr + 1;
        }

        $classOpener = $tokens[$stackPtr]['scope_opener'];
        $classCloser = $tokens[$stackPtr]['scope_closer'];
        $classLevel  = $tokens[$stackPtr]['level'];

        assert(is_int($classOpener));
        assert(is_int($classCloser));
        assert(is_int($classLevel));

        $methods = [];
        $ptr     = $classOpener;

        while ($ptr < $classCloser) {
            $nextFunc = $phpcsFile->findNext(T_FUNCTION, $ptr + 1, $classCloser);

            if ($nextFunc === false) {
                break;
            }

            if ($tokens[$nextFunc]['level'] !== $classLevel + 1) {
                $ptr = $nextFunc;

                continue;
            }

            $name = $phpcsFile->getDeclarationName($nextFunc);

            if ($name === '') {
                $ptr = $nextFunc;

                continue;
            }

            $method    = $this->buildMethodInfo($tokens, $nextFunc, $name);
            $methods[] = $method;
            $ptr       = $method['blockEnd'];
        }

        if (count($methods) <= 1) {
            return $stackPtr + 1;
        }

        $expected = $this->computeExpectedOrder($methods);

        // Compare by funcPtr identity — avoids name collisions
        $isCorrect = true;

        for ($i = 0, $count = count($methods); $i < $count; ++$i) {
            if ($methods[$i]['funcPtr'] !== $expected[$i]['funcPtr']) {
                $isCorrect = false;

                break;
            }
        }

        if ($isCorrect) {
            return $stackPtr + 1;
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

        if ($fix) {
            $this->fixOrder($phpcsFile, $methods, $expected);
        }

        return $stackPtr + 1;
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_CLASS, T_ENUM];
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function skipBackwardsOverWhitespace(array $tokens, int $ptr): int
    {
        while ($ptr > 0 && $tokens[$ptr]['code'] === T_WHITESPACE) {
            --$ptr;
        }

        return $ptr;
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function skipLeadingAttributes(array $tokens, int $ptr): int
    {
        while ($ptr > 0) {
            $check = $this->skipBackwardsOverWhitespace($tokens, $ptr - 1);

            if ($tokens[$check]['code'] !== T_ATTRIBUTE_END) {
                break;
            }

            $opener = $tokens[$check]['attribute_opener'];
            assert(is_int($opener));

            $ptr = $opener;
        }

        return $ptr;
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function skipLeadingDocblock(array $tokens, int $ptr): int
    {
        $check = $this->skipBackwardsOverWhitespace($tokens, $ptr - 1);

        if ($tokens[$check]['code'] === T_DOC_COMMENT_CLOSE_TAG) {
            $opener = $tokens[$check]['comment_opener'];
            assert(is_int($opener));

            return $opener;
        }

        return $ptr;
    }
}
