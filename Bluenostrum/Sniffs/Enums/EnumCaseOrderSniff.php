<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Enums;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

use function array_last;
use function assert;
use function count;
use function implode;
use function is_int;
use function is_string;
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

    /**
     * @param array<int, array<string, mixed>> $tokens
     *
     * @return CaseInfo
     */
    private function buildCaseInfo(File $phpcsFile, array $tokens, int $casePtr, int $blockEnd, string $name): array
    {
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

    /** @param array<int, array<string, mixed>> $tokens */
    private function findBlockStart(array $tokens, int $casePtr): int
    {
        $ptr = $this->skipLeadingAttributes($tokens, $casePtr);

        return $this->skipLeadingDocblock($tokens, $ptr);
    }

    /**
     * @param list<CaseInfo> $actual
     * @param list<CaseInfo> $expected
     */
    private function fixOrder(File $phpcsFile, array $actual, array $expected): void
    {
        /** @var array<int, array<string, mixed>> $tokens */
        $tokens = $phpcsFile->getTokens();
        $fixer  = $phpcsFile->fixer;

        $regionStart = $actual[0]['contentStart'];

        /** @psalm-var CaseInfo $lastCase */
        $lastCase = array_last($actual);

        $regionEnd = $lastCase['blockEnd'];

        $blocks = [];

        foreach ($expected as $case) {
            $blocks[] = $this->getTokenContent($tokens, $case['contentStart'], $case['blockEnd']);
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

        $opener = $tokens[$stackPtr]['scope_opener'];
        $closer = $tokens[$stackPtr]['scope_closer'];
        assert(is_int($opener));
        assert(is_int($closer));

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

            $name = $tokens[$namePtr]['content'];
            assert(is_string($name));

            $cases[] = $this->buildCaseInfo($phpcsFile, $tokens, $casePtr, $semicolon, $name);
        }

        $expected = $this->computeExpectedOrder($cases);

        $isCorrect = true;

        for ($i = 0, $count = count($cases); $i < $count; ++$i) {
            if ($cases[$i]['casePtr'] !== $expected[$i]['casePtr']) {
                $isCorrect = false;

                break;
            }
        }

        if ($isCorrect) {
            return;
        }

        $fix = $phpcsFile->addFixableError(
            sprintf(
                'Enum case "%s" is out of order. Expected "%s" at this position.',
                $cases[$i]['name'],
                $expected[$i]['name'],
            ),
            $cases[$i]['casePtr'],
            self::CODE_INCORRECT_ORDER,
        );

        if (! $fix) {
            return;
        }

        $this->fixOrder($phpcsFile, $cases, $expected);
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_ENUM];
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
