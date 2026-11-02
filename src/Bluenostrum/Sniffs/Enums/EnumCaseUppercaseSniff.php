<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Enums;

use Bluenostrum\Helpers\TokenStack;
use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

use function preg_match;
use function sprintf;

use const T_ENUM;
use const T_ENUM_CASE;
use const T_STRING;

/**
 * Requires every enum case to be named in UPPERCASE (UPPER_CASE).
 *
 * Applies to both pure and backed enums. Violations are reported but not
 * auto-fixed, because renaming a case would silently break every reference to
 * it elsewhere in the codebase.
 */
final class EnumCaseUppercaseSniff implements Sniff
{
    public const string CODE_NOT_UPPERCASE = 'NotUppercase';

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): void
    {
        $tokens = TokenStack::fromFile($phpcsFile);
        $opener = $tokens->findPointer($stackPtr, 'scope_opener');

        if ($opener === null) {
            return;
        }

        $closer = $tokens->pointer($stackPtr, 'scope_closer');

        $ptr = $opener;

        while (($casePtr = $phpcsFile->findNext(T_ENUM_CASE, $ptr + 1, $closer)) !== false) {
            $ptr     = $casePtr;
            $namePtr = $phpcsFile->findNext(T_STRING, $casePtr, $closer);

            if ($namePtr === false) {
                continue;
            }

            $name = $tokens->content($namePtr);

            if (preg_match('/^[A-Z][A-Z0-9_]*\z/', $name) === 1) {
                continue;
            }

            $phpcsFile->addError(
                sprintf('Enum case "%s" must be UPPERCASE.', $name),
                $namePtr,
                self::CODE_NOT_UPPERCASE,
            );
        }
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_ENUM];
    }
}
