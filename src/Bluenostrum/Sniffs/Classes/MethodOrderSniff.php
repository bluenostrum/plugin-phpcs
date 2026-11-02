<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Classes;

use Bluenostrum\Helpers\TokenStack;
use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

use function array_column;
use function array_map;
use function assert;
use function implode;
use function in_array;
use function is_int;
use function max;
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

    /** @return MethodInfo */
    private function buildMethodInfo(File $phpcsFile, TokenStack $tokens, int $funcPtr, string $name): array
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

    private function findBlockEnd(TokenStack $tokens, int $funcPtr): int
    {
        $closer = $tokens->findPointer($funcPtr, 'scope_closer');

        if ($closer !== null) {
            return $closer;
        }

        $ptr = $tokens->pointer($funcPtr, 'parenthesis_closer');

        while ($tokens->exists($ptr) && $tokens->code($ptr) !== T_SEMICOLON) {
            ++$ptr;
        }

        return $ptr;
    }

    private function findBlockStart(TokenStack $tokens, int $funcPtr): int
    {
        $ptr  = $funcPtr;
        $prev = $this->previousNonWhitespace($tokens, $ptr);

        while (in_array($tokens->code($prev), self::MODIFIER_CODES, true)) {
            $ptr  = $prev;
            $prev = $this->previousNonWhitespace($tokens, $ptr);
        }

        $ptr = $this->skipLeadingAttributes($tokens, $ptr);

        return $this->skipLeadingDocblock($tokens, $ptr);
    }

    /**
     * Returns the first method out of place, paired with the method expected
     * in its position, or null when the order is correct.
     *
     * @param list<MethodInfo> $actual
     * @param list<MethodInfo> $expected
     *
     * @return array{MethodInfo, MethodInfo}|null
     */
    private function findFirstMismatch(array $actual, array $expected): array|null
    {
        $pairs = array_map(
            /**
             * @param MethodInfo $found
             * @param MethodInfo $wanted
             *
             * @return array{MethodInfo, MethodInfo}
             */
            static fn (array $found, array $wanted): array => [$found, $wanted],
            $actual,
            $expected,
        );

        foreach ($pairs as [$found, $wanted]) {
            if ($found['funcPtr'] !== $wanted['funcPtr']) {
                return [$found, $wanted];
            }
        }

        return null;
    }

    /**
     * @param list<MethodInfo> $actual
     * @param list<MethodInfo> $expected
     */
    private function fixOrder(File $phpcsFile, TokenStack $tokens, array $actual, array $expected): void
    {
        $fixer = $phpcsFile->fixer;

        // Only a list with a mismatch is reordered, so it is never empty. The
        // blocks are in source order: the region runs from the first to the last.
        assert($actual !== []);

        $regionStart = $actual[0]['contentStart'];
        $regionEnd   = max(array_column($actual, 'blockEnd'));

        $blocks = [];

        foreach ($expected as $method) {
            $blocks[] = $tokens->contentBetween($method['contentStart'], $method['blockEnd']);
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

    /**
     * Returns the closest token before the given one that is not whitespace.
     */
    private function previousNonWhitespace(TokenStack $tokens, int $ptr): int
    {
        do {
            --$ptr;
        } while ($tokens->code($ptr) === T_WHITESPACE);

        return $ptr;
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): void
    {
        $tokens      = TokenStack::fromFile($phpcsFile);
        $classOpener = $tokens->findPointer($stackPtr, 'scope_opener');

        if ($classOpener === null) {
            return;
        }

        $classCloser = $tokens->pointer($stackPtr, 'scope_closer');
        $classLevel  = $tokens->level($stackPtr);

        $methods = [];
        $ptr     = $classOpener;

        while (($ptr = $phpcsFile->findNext(T_FUNCTION, $ptr + 1, $classCloser)) !== false) {
            if ($tokens->level($ptr) !== $classLevel + 1) {
                continue;
            }

            $name = $phpcsFile->getDeclarationName($ptr);

            if ($name === '') {
                continue;
            }

            $methods[] = $this->buildMethodInfo($phpcsFile, $tokens, $ptr, $name);
        }

        $expected = $this->computeExpectedOrder($methods);

        $mismatch = $this->findFirstMismatch($methods, $expected);

        if ($mismatch === null) {
            return;
        }

        [$found, $wanted] = $mismatch;

        $fix = $phpcsFile->addFixableError(
            sprintf(
                'Method "%s()" is out of order. Expected "%s()" at this position.',
                $found['name'],
                $wanted['name'],
            ),
            $found['funcPtr'],
            self::CODE_INCORRECT_ORDER,
        );

        if (! $fix) {
            return;
        }

        $this->fixOrder($phpcsFile, $tokens, $methods, $expected);
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_CLASS, T_ENUM];
    }

    private function skipLeadingAttributes(TokenStack $tokens, int $ptr): int
    {
        $check = $this->previousNonWhitespace($tokens, $ptr);

        while ($tokens->code($check) === T_ATTRIBUTE_END) {
            $ptr   = $tokens->pointer($check, 'attribute_opener');
            $check = $this->previousNonWhitespace($tokens, $ptr);
        }

        return $ptr;
    }

    private function skipLeadingDocblock(TokenStack $tokens, int $ptr): int
    {
        $check = $this->previousNonWhitespace($tokens, $ptr);

        if ($tokens->code($check) === T_DOC_COMMENT_CLOSE_TAG) {
            return $tokens->pointer($check, 'comment_opener');
        }

        return $ptr;
    }
}
