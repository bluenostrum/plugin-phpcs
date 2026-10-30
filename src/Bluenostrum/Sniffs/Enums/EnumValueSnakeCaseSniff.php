<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Enums;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

use function assert;
use function is_int;
use function is_string;
use function preg_match;
use function sprintf;
use function substr;

use const T_CONSTANT_ENCAPSED_STRING;
use const T_ENUM;
use const T_ENUM_CASE;
use const T_EQUAL;
use const T_STRING;
use const T_WHITESPACE;

/**
 * Requires every string-backed enum value to be written in snake_case.
 *
 * Only string-backed enums are inspected; pure and int-backed enums are
 * ignored. Violations are reported but not auto-fixed, because rewriting a
 * value would silently change the data persisted for that case.
 */
final class EnumValueSnakeCaseSniff implements Sniff
{
    public const string CODE_NOT_SNAKE_CASE = 'NotSnakeCase';

    /**
     * Validates the snake_case rule for the value of a single case.
     *
     * @param array<int, array<string, mixed>> $tokens
     */
    private function checkValue(File $phpcsFile, array $tokens, int $casePtr): void
    {
        $end      = $phpcsFile->findEndOfStatement($casePtr);
        $equalPtr = $phpcsFile->findNext(T_EQUAL, $casePtr, $end);

        if ($equalPtr === false) {
            return;
        }

        $valuePtr = $phpcsFile->findNext(T_WHITESPACE, $equalPtr + 1, $end, true);

        if ($valuePtr === false || $tokens[$valuePtr]['code'] !== T_CONSTANT_ENCAPSED_STRING) {
            return;
        }

        $raw = $tokens[$valuePtr]['content'];
        assert(is_string($raw));

        $value = substr($raw, 1, -1);

        if (preg_match('/^[a-z0-9]+(_[a-z0-9]+)*\z/', $value) === 1) {
            return;
        }

        $phpcsFile->addError(
            sprintf('Enum string value "%s" must be snake_case.', $value),
            $valuePtr,
            self::CODE_NOT_SNAKE_CASE,
        );
    }

    /**
     * The backing type is the only token between the enum keyword and its
     * body that can hold the reserved type name `string`.
     */
    private function isStringBacked(File $phpcsFile, int $stackPtr, int $opener): bool
    {
        return $phpcsFile->findNext(T_STRING, $stackPtr, $opener, value: 'string') !== false;
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): void
    {
        /** @var array<int, array<string, mixed>> $tokens */
        $tokens = $phpcsFile->getTokens();

        if (($tokens[$stackPtr]['scope_opener'] ?? null) === null) {
            return;
        }

        $opener = $tokens[$stackPtr]['scope_opener'];
        $closer = $tokens[$stackPtr]['scope_closer'];
        assert(is_int($opener));
        assert(is_int($closer));

        if (! $this->isStringBacked($phpcsFile, $stackPtr, $opener)) {
            return;
        }

        $ptr = $opener;

        while (($ptr = $phpcsFile->findNext(T_ENUM_CASE, $ptr + 1, $closer)) !== false) {
            $this->checkValue($phpcsFile, $tokens, $ptr);
        }
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_ENUM];
    }
}
