<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Enums;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

use function assert;
use function count;
use function is_int;
use function is_string;
use function rtrim;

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
     * @param array<int, array<string, mixed>> $tokens
     *
     * @return list<CaseInfo>
     */
    private function collectCases(File $phpcsFile, array $tokens, int $stackPtr): array
    {
        $opener    = $tokens[$stackPtr]['scope_opener'];
        $closer    = $tokens[$stackPtr]['scope_closer'];
        $enumLevel = $tokens[$stackPtr]['level'];
        assert(is_int($opener));
        assert(is_int($closer));
        assert(is_int($enumLevel));

        $cases = [];
        $ptr   = $opener;

        while (($casePtr = $phpcsFile->findNext(T_ENUM_CASE, $ptr + 1, $closer)) !== false) {
            $ptr = $casePtr;

            if ($tokens[$casePtr]['level'] !== $enumLevel + 1) {
                continue;
            }

            $semicolon = $phpcsFile->findNext(T_SEMICOLON, $casePtr + 1, $closer);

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

    /** @param array<int, array<string, mixed>> $tokens */
    private function findBlockStart(array $tokens, int $casePtr): int
    {
        $ptr = $this->skipLeadingAttributes($tokens, $casePtr);

        return $this->skipLeadingDocblock($tokens, $ptr);
    }

    /**
     * Splits the region between two cases and fixes it to a single blank line.
     *
     * @param array<int, array<string, mixed>> $tokens
     */
    private function fixSpacing(File $phpcsFile, array $tokens, int $regionStart, int $regionEnd, int $blockStart): void
    {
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

    /** @param array<int, array<string, mixed>> $tokens */
    private function getLineIndent(array $tokens, int $stackPtr): string
    {
        $line  = $this->lineOf($tokens, $stackPtr);
        $first = $stackPtr;

        while ($first > 0 && $this->lineOf($tokens, $first - 1) === $line) {
            --$first;
        }

        if ($tokens[$first]['code'] !== T_WHITESPACE) {
            return '';
        }

        $content = $tokens[$first]['content'];
        assert(is_string($content));

        return rtrim($content, "\r\n");
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function isWhitespaceRegion(array $tokens, int $start, int $end): bool
    {
        for ($i = $start; $i <= $end; ++$i) {
            if ($tokens[$i]['code'] !== T_WHITESPACE) {
                return false;
            }
        }

        return true;
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function lineOf(array $tokens, int $ptr): int
    {
        $line = $tokens[$ptr]['line'];
        assert(is_int($line));

        return $line;
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): int
    {
        /** @var array<int, array<string, mixed>> $tokens */
        $tokens = $phpcsFile->getTokens();

        if (($tokens[$stackPtr]['scope_opener'] ?? null) === null) {
            return $stackPtr + 1;
        }

        $cases = $this->collectCases($phpcsFile, $tokens, $stackPtr);

        for ($i = 1, $count = count($cases); $i < $count; ++$i) {
            $prevSemicolon = $cases[$i - 1]['semicolon'];
            $blockStart    = $cases[$i]['blockStart'];

            $blankLines = $this->lineOf($tokens, $blockStart) - $this->lineOf($tokens, $prevSemicolon) - 1;

            if ($blankLines === 1) {
                continue;
            }

            $regionStart = $prevSemicolon + 1;
            $regionEnd   = $blockStart - 1;

            if ($regionStart > $regionEnd || ! $this->isWhitespaceRegion($tokens, $regionStart, $regionEnd)) {
                $phpcsFile->addError(
                    'Enum cases must be separated by exactly one blank line.',
                    $cases[$i]['casePtr'],
                    self::CODE_INCORRECT_BLANK_LINE,
                );

                continue;
            }

            $fix = $phpcsFile->addFixableError(
                'Enum cases must be separated by exactly one blank line.',
                $cases[$i]['casePtr'],
                self::CODE_INCORRECT_BLANK_LINE,
            );

            if (! $fix) {
                continue;
            }

            $this->fixSpacing($phpcsFile, $tokens, $regionStart, $regionEnd, $blockStart);
        }

        return $stackPtr + 1;
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_ENUM];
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
