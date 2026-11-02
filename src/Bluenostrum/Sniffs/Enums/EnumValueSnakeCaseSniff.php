<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Enums;

use Bluenostrum\Helpers\TokenStack;
use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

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
     */
    private function checkValue(File $phpcsFile, TokenStack $tokens, int $casePtr): void
    {
        $end      = $phpcsFile->findEndOfStatement($casePtr);
        $equalPtr = $phpcsFile->findNext(T_EQUAL, $casePtr, $end);

        if ($equalPtr === false) {
            return;
        }

        $valuePtr = $phpcsFile->findNext(T_WHITESPACE, $equalPtr + 1, $end, true);

        if ($valuePtr === false || $tokens->code($valuePtr) !== T_CONSTANT_ENCAPSED_STRING) {
            return;
        }

        $value = substr($tokens->content($valuePtr), 1, -1);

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
        $tokens = TokenStack::fromFile($phpcsFile);
        $opener = $tokens->findPointer($stackPtr, 'scope_opener');

        if ($opener === null) {
            return;
        }

        $closer = $tokens->pointer($stackPtr, 'scope_closer');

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
