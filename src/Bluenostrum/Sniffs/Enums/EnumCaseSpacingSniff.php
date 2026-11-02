<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Enums;

use Bluenostrum\Helpers\TokenStack;
use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

use const T_ATTRIBUTE_END;
use const T_DOC_COMMENT_CLOSE_TAG;
use const T_ENUM;
use const T_ENUM_CASE;
use const T_SEMICOLON;
use const T_WHITESPACE;

/**
 * Enforces exactly one blank line between consecutive enum cases.
 *
 * Any leading docblock or attributes attached to a case are treated as part of
 * that case, so the blank line is placed before them. This sniff includes an
 * auto-fixer, which only acts when the gap between two cases is pure whitespace
 * (a trailing comment between cases is reported but left untouched).
 *
 * @psalm-type CaseInfo = array{casePtr: int, blockStart: int, semicolon: int}
 * @phpstan-type CaseInfo = array{casePtr: int, blockStart: int, semicolon: int}
 */
final class EnumCaseSpacingSniff implements Sniff
{
    public const string CODE_INCORRECT_BLANK_LINE = 'IncorrectBlankLine';

    /**
     * Checks the gap between the previous case's semicolon and the given case.
     *
     * @param CaseInfo $case
     */
    private function checkGap(File $phpcsFile, TokenStack $tokens, int $prevSemicolon, array $case): void
    {
        $blockStart = $case['blockStart'];
        $blankLines = $tokens->line($blockStart) - $tokens->line($prevSemicolon) - 1;

        if ($blankLines === 1) {
            return;
        }

        $regionStart = $prevSemicolon + 1;
        $regionEnd   = $blockStart - 1;

        if ($regionStart > $regionEnd || ! $this->isWhitespaceRegion($tokens, $regionStart, $regionEnd)) {
            $phpcsFile->addError(
                'Enum cases must be separated by exactly one blank line.',
                $case['casePtr'],
                self::CODE_INCORRECT_BLANK_LINE,
            );

            return;
        }

        $fix = $phpcsFile->addFixableError(
            'Enum cases must be separated by exactly one blank line.',
            $case['casePtr'],
            self::CODE_INCORRECT_BLANK_LINE,
        );

        if (! $fix) {
            return;
        }

        $this->fixSpacing($phpcsFile, $tokens, $regionStart, $regionEnd, $blockStart);
    }

    /** @return list<CaseInfo> */
    private function collectCases(File $phpcsFile, TokenStack $tokens, int $stackPtr, int $opener): array
    {
        $closer    = $tokens->pointer($stackPtr, 'scope_closer');
        $enumLevel = $tokens->level($stackPtr);

        $cases = [];
        $ptr   = $opener;

        while (($casePtr = $phpcsFile->findNext(T_ENUM_CASE, $ptr + 1, $closer)) !== false) {
            $ptr = $casePtr;

            if ($tokens->level($casePtr) !== $enumLevel + 1) {
                continue;
            }

            $semicolon = $phpcsFile->findNext(T_SEMICOLON, $casePtr, $closer);

            if ($semicolon === false) {
                break;
            }

            $cases[] = [
                'casePtr'    => $casePtr,
                'blockStart' => $this->findBlockStart($tokens, $casePtr),
                'semicolon'  => $semicolon,
            ];
            $ptr     = $semicolon;
        }

        return $cases;
    }

    private function findBlockStart(TokenStack $tokens, int $casePtr): int
    {
        $ptr = $this->skipLeadingAttributes($tokens, $casePtr);

        return $this->skipLeadingDocblock($tokens, $ptr);
    }

    /**
     * Splits the region between two cases and fixes it to a single blank line.
     */
    private function fixSpacing(
        File $phpcsFile,
        TokenStack $tokens,
        int $regionStart,
        int $regionEnd,
        int $blockStart,
    ): void {
        $eol    = $phpcsFile->eolChar;
        $indent = $this->getLineIndent($tokens, $blockStart);

        $fixer = $phpcsFile->fixer;
        $fixer->beginChangeset();
        $fixer->replaceToken($regionStart, $eol . $eol . $indent);

        for ($i = $regionStart + 1; $i <= $regionEnd; ++$i) {
            $fixer->replaceToken($i, '');
        }

        $fixer->endChangeset();
    }

    private function getLineIndent(TokenStack $tokens, int $stackPtr): string
    {
        $line  = $tokens->line($stackPtr);
        $first = $stackPtr;

        while ($first > 0 && $tokens->line($first - 1) === $line) {
            --$first;
        }

        if ($tokens->code($first) !== T_WHITESPACE) {
            return '';
        }

        return $tokens->content($first);
    }

    private function isWhitespaceRegion(TokenStack $tokens, int $start, int $end): bool
    {
        for ($i = $start; $i <= $end; ++$i) {
            if ($tokens->code($i) !== T_WHITESPACE) {
                return false;
            }
        }

        return true;
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): void
    {
        $tokens = TokenStack::fromFile($phpcsFile);
        $opener = $tokens->findPointer($stackPtr, 'scope_opener');

        if ($opener === null) {
            return;
        }

        $prevSemicolon = null;

        foreach ($this->collectCases($phpcsFile, $tokens, $stackPtr, $opener) as $case) {
            if ($prevSemicolon !== null) {
                $this->checkGap($phpcsFile, $tokens, $prevSemicolon, $case);
            }

            $prevSemicolon = $case['semicolon'];
        }
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_ENUM];
    }

    private function skipBackwardsOverWhitespace(TokenStack $tokens, int $ptr): int
    {
        while ($tokens->code($ptr) === T_WHITESPACE) {
            --$ptr;
        }

        return $ptr;
    }

    private function skipLeadingAttributes(TokenStack $tokens, int $ptr): int
    {
        $check = $this->skipBackwardsOverWhitespace($tokens, $ptr - 1);

        while ($tokens->code($check) === T_ATTRIBUTE_END) {
            $ptr   = $tokens->pointer($check, 'attribute_opener');
            $check = $this->skipBackwardsOverWhitespace($tokens, $ptr - 1);
        }

        return $ptr;
    }

    private function skipLeadingDocblock(TokenStack $tokens, int $ptr): int
    {
        $check = $this->skipBackwardsOverWhitespace($tokens, $ptr - 1);

        if ($tokens->code($check) === T_DOC_COMMENT_CLOSE_TAG) {
            return $tokens->pointer($check, 'comment_opener');
        }

        return $ptr;
    }
}
