<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Enums;

use Bluenostrum\Helpers\TokenStack;
use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

use function array_column;
use function array_map;
use function assert;
use function implode;
use function is_int;
use function max;
use function sprintf;
use function strtolower;
use function usort;

use const T_ATTRIBUTE_END;
use const T_DOC_COMMENT_CLOSE_TAG;
use const T_ENUM;
use const T_ENUM_CASE;
use const T_SEMICOLON;
use const T_STRING;
use const T_WHITESPACE;

/**
 * Enforces alphabetical ordering of enum cases.
 *
 * Cases are compared case-insensitively by name. This sniff includes an
 * auto-fixer that reorders all cases in a single pass, preserving any leading
 * docblock or attributes attached to each case.
 *
 * @psalm-type CaseInfo = array{
 *     casePtr: int,
 *     name: string,
 *     blockEnd: int,
 *     contentStart: int,
 * }
 * @phpstan-type CaseInfo = array{
 *     casePtr: int,
 *     name: string,
 *     blockEnd: int,
 *     contentStart: int,
 * }
 */
final class EnumCaseOrderSniff implements Sniff
{
    public const string CODE_INCORRECT_ORDER = 'IncorrectCaseOrder';

    /** @return CaseInfo */
    private function buildCaseInfo(
        File $phpcsFile,
        TokenStack $tokens,
        int $casePtr,
        int $blockEnd,
        string $name,
    ): array {
        $contentStart = $phpcsFile->findFirstOnLine([], $this->findBlockStart($tokens, $casePtr), true);
        assert(is_int($contentStart));

        return [
            'casePtr'      => $casePtr,
            'name'         => $name,
            'blockEnd'     => $blockEnd,
            'contentStart' => $contentStart,
        ];
    }

    /**
     * @param list<CaseInfo> $cases
     *
     * @return list<CaseInfo>
     */
    private function computeExpectedOrder(array $cases): array
    {
        $sorted = $cases;

        usort(
            $sorted,
            /**
             * @param CaseInfo $a
             * @param CaseInfo $b
             */
            static fn (array $a, array $b): int => strtolower($a['name']) <=> strtolower($b['name']),
        );

        return $sorted;
    }

    private function findBlockStart(TokenStack $tokens, int $casePtr): int
    {
        $ptr = $this->skipLeadingAttributes($tokens, $casePtr);

        return $this->skipLeadingDocblock($tokens, $ptr);
    }

    /**
     * Returns the first case out of place, paired with the case expected
     * in its position, or null when the order is correct.
     *
     * @param list<CaseInfo> $actual
     * @param list<CaseInfo> $expected
     *
     * @return array{CaseInfo, CaseInfo}|null
     */
    private function findFirstMismatch(array $actual, array $expected): array|null
    {
        $pairs = array_map(
            /**
             * @param CaseInfo $found
             * @param CaseInfo $wanted
             *
             * @return array{CaseInfo, CaseInfo}
             */
            static fn (array $found, array $wanted): array => [$found, $wanted],
            $actual,
            $expected,
        );

        foreach ($pairs as [$found, $wanted]) {
            if ($found['casePtr'] !== $wanted['casePtr']) {
                return [$found, $wanted];
            }
        }

        return null;
    }

    /**
     * @param list<CaseInfo> $actual
     * @param list<CaseInfo> $expected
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

        foreach ($expected as $case) {
            $blocks[] = $tokens->contentBetween($case['contentStart'], $case['blockEnd']);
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
        $tokens = TokenStack::fromFile($phpcsFile);
        $opener = $tokens->findPointer($stackPtr, 'scope_opener');

        if ($opener === null) {
            return;
        }

        $closer = $tokens->pointer($stackPtr, 'scope_closer');

        $cases   = [];
        $casePtr = $opener;

        while (($casePtr = $phpcsFile->findNext(T_ENUM_CASE, $casePtr + 1, $closer)) !== false) {
            $semicolon = $phpcsFile->findNext(T_SEMICOLON, $casePtr, $closer);

            if ($semicolon === false) {
                break;
            }

            $namePtr = $phpcsFile->findNext(T_STRING, $casePtr, $semicolon);

            if ($namePtr === false) {
                continue;
            }

            $cases[] = $this->buildCaseInfo($phpcsFile, $tokens, $casePtr, $semicolon, $tokens->content($namePtr));
        }

        $expected = $this->computeExpectedOrder($cases);

        $mismatch = $this->findFirstMismatch($cases, $expected);

        if ($mismatch === null) {
            return;
        }

        [$found, $wanted] = $mismatch;

        $fix = $phpcsFile->addFixableError(
            sprintf(
                'Enum case "%s" is out of order. Expected "%s" at this position.',
                $found['name'],
                $wanted['name'],
            ),
            $found['casePtr'],
            self::CODE_INCORRECT_ORDER,
        );

        if (! $fix) {
            return;
        }

        $this->fixOrder($phpcsFile, $tokens, $cases, $expected);
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_ENUM];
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
