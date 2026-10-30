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
use function strlen;
use function substr;

use const T_COLON;
use const T_CONSTANT_ENCAPSED_STRING;
use const T_ENUM;
use const T_ENUM_CASE;
use const T_EQUAL;
use const T_SEMICOLON;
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
    private function checkValue(File $phpcsFile, array $tokens, int $casePtr, int $closer): void
    {
        $semicolon = $phpcsFile->findNext(T_SEMICOLON, $casePtr + 1, $closer);
        $end       = $semicolon === false ? $closer : $semicolon;

        $equalPtr = $phpcsFile->findNext(T_EQUAL, $casePtr + 1, $end);

        if ($equalPtr === false) {
            return;
        }

        $valuePtr = $phpcsFile->findNext(T_WHITESPACE, $equalPtr + 1, $end, true);

        if ($valuePtr === false || $tokens[$valuePtr]['code'] !== T_CONSTANT_ENCAPSED_STRING) {
            return;
        }

        $raw = $tokens[$valuePtr]['content'];
        assert(is_string($raw));

        $value = strlen($raw) < 2 ? $raw : substr($raw, 1, -1);

        if (preg_match('/^[a-z0-9]+(_[a-z0-9]+)*$/D', $value) === 1) {
            return;
        }

        $phpcsFile->addError(
            sprintf('Enum string value "%s" must be snake_case.', $value),
            $valuePtr,
            self::CODE_NOT_SNAKE_CASE,
        );
    }

    /**
     * Returns the scalar backing type ('string' or 'int') of the enum, or null
     * when the enum is not backed.
     *
     * @param array<int, array<string, mixed>> $tokens
     */
    private function getBackingType(File $phpcsFile, array $tokens, int $stackPtr, int $opener): string|null
    {
        $colon = $phpcsFile->findNext(T_COLON, $stackPtr + 1, $opener);

        if ($colon === false) {
            return null;
        }

        $typePtr = $phpcsFile->findNext(T_WHITESPACE, $colon + 1, $opener, true);

        if ($typePtr === false || $tokens[$typePtr]['code'] !== T_STRING) {
            return null;
        }

        $type = $tokens[$typePtr]['content'];
        assert(is_string($type));

        return $type;
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): int
    {
        /** @var array<int, array<string, mixed>> $tokens */
        $tokens = $phpcsFile->getTokens();

        if (($tokens[$stackPtr]['scope_opener'] ?? null) === null) {
            return $stackPtr + 1;
        }

        $opener = $tokens[$stackPtr]['scope_opener'];
        $closer = $tokens[$stackPtr]['scope_closer'];
        assert(is_int($opener));
        assert(is_int($closer));

        if ($this->getBackingType($phpcsFile, $tokens, $stackPtr, $opener) !== 'string') {
            return $stackPtr + 1;
        }

        $ptr = $opener;

        while (($casePtr = $phpcsFile->findNext(T_ENUM_CASE, $ptr + 1, $closer)) !== false) {
            $ptr = $casePtr;
            $this->checkValue($phpcsFile, $tokens, $casePtr, $closer);
        }

        return $stackPtr + 1;
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_ENUM];
    }
}
