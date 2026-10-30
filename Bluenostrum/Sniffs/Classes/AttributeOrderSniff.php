<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Classes;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

use function assert;
use function count;
use function implode;
use function in_array;
use function is_int;
use function is_string;
use function sprintf;
use function strtolower;
use function usort;

use const T_ATTRIBUTE;
use const T_ATTRIBUTE_END;
use const T_COMMA;
use const T_NAME_FULLY_QUALIFIED;
use const T_NAME_QUALIFIED;
use const T_NAME_RELATIVE;
use const T_NS_SEPARATOR;
use const T_STRING;
use const T_WHITESPACE;

/**
 * Enforces alphabetical ordering of PHP attributes.
 *
 * When a declaration has multiple attribute groups (#[...]), they must
 * appear in alphabetical order by attribute name. Within a single
 * attribute group containing multiple attributes (#[A, B]), they must
 * also be sorted alphabetically.
 *
 * This sniff includes an auto-fixer.
 *
 * @psalm-type AttributeInfo = array{
 *     name: string,
 *     start: int,
 *     end: int,
 * }
 * @phpstan-type AttributeInfo = array{
 *     name: string,
 *     start: int,
 *     end: int,
 * }
 */
final class AttributeOrderSniff implements Sniff
{
    public const string CODE_INCORRECT_ORDER = 'IncorrectOrder';

    /** @param array<int, array<string, mixed>> $tokens */
    private function checkIntraGroupOrder(File $phpcsFile, array $tokens, int $opener): void
    {
        $closer = $tokens[$opener]['attribute_closer'];
        assert(is_int($closer));

        $attributes = $this->collectIntraGroupAttributes($tokens, $opener, $closer);

        if (count($attributes) <= 1) {
            return;
        }

        $expected = $attributes;

        usort(
            $expected,
            /**
             * @param AttributeInfo $a
             * @param AttributeInfo $b
             */
            static fn (array $a, array $b): int => strtolower($a['name']) <=> strtolower($b['name']),
        );

        $isCorrect = true;

        for ($i = 0, $count = count($attributes); $i < $count; ++$i) {
            if ($attributes[$i]['name'] !== $expected[$i]['name']) {
                $isCorrect = false;

                break;
            }
        }

        if ($isCorrect) {
            return;
        }

        $fix = $phpcsFile->addFixableError(
            sprintf(
                'Attribute %s is out of order. Expected %s at this position.',
                $attributes[$i]['name'],
                $expected[$i]['name'],
            ),
            $attributes[$i]['start'],
            self::CODE_INCORRECT_ORDER,
        );

        if (! $fix) {
            return;
        }

        $this->fixIntraGroupOrder($phpcsFile, $tokens, $opener, $closer, $expected);
    }

    /**
     * @param array<int, array<string, mixed>> $tokens
     *
     * @return list<AttributeInfo>
     */
    private function collectConsecutiveGroups(array $tokens, int $firstOpener): array
    {
        $groups = [];
        $ptr    = $firstOpener;

        while (($tokens[$ptr] ?? null) !== null && $tokens[$ptr]['code'] === T_ATTRIBUTE) {
            $closer = $tokens[$ptr]['attribute_closer'];
            assert(is_int($closer));

            $name     = $this->resolveGroupName($tokens, $ptr);
            $groups[] = [
                'name'  => $name,
                'start' => $ptr,
                'end'   => $closer,
            ];

            $next = $closer + 1;

            while (($tokens[$next] ?? null) !== null && $tokens[$next]['code'] === T_WHITESPACE) {
                ++$next;
            }

            if (($tokens[$next] ?? null) === null || $tokens[$next]['code'] !== T_ATTRIBUTE) {
                break;
            }

            $ptr = $next;
        }

        return $groups;
    }

    /**
     * @param array<int, array<string, mixed>> $tokens
     *
     * @return list<AttributeInfo>
     */
    private function collectIntraGroupAttributes(array $tokens, int $opener, int $closer): array
    {
        $attributes = [];
        $ptr        = $opener + 1;

        while ($ptr < $closer) {
            while ($ptr < $closer && $tokens[$ptr]['code'] === T_WHITESPACE) {
                ++$ptr;
            }

            if ($ptr >= $closer) {
                break;
            }

            $name  = $this->resolveAttributeName($tokens, $ptr);
            $start = $ptr;

            if ($name === '') {
                ++$ptr;

                continue;
            }

            // Advance to comma or closer to find end of this attribute.
            $depth = 0;

            while ($ptr < $closer) {
                $code = $tokens[$ptr]['code'];
                assert(is_int($code) || is_string($code));

                if ($code === T_COMMA && $depth === 0) {
                    break;
                }

                $content = $tokens[$ptr]['content'];
                assert(is_string($content));

                if ($content === '(') {
                    ++$depth;
                }

                if ($content === ')') {
                    --$depth;
                }

                ++$ptr;
            }

            $end          = $ptr - 1;
            $attributes[] = [
                'name'  => $name,
                'start' => $start,
                'end'   => $end,
            ];
            if ($ptr >= $closer) {
                continue;
            }

            if ($tokens[$ptr]['code'] !== T_COMMA) {
                continue;
            }

            ++$ptr;
        }

        return $attributes;
    }

    /**
     * @param array<int, array<string, mixed>> $tokens
     * @param list<AttributeInfo>              $actual
     * @param list<AttributeInfo>              $expected
     */
    private function fixGroupOrder(File $phpcsFile, array $tokens, array $actual, array $expected): void
    {
        assert($actual !== []);

        $fixer = $phpcsFile->fixer;

        $regionStart = $actual[0]['start'];
        $lastGroup   = $actual[count($actual) - 1];
        $regionEnd   = $lastGroup['end'];

        // Capture the whitespace between first two groups as the separator.
        $separator = $this->getTokenContent($tokens, $actual[0]['end'] + 1, $actual[1]['start'] - 1);

        $blocks = [];

        foreach ($expected as $group) {
            $blocks[] = $this->getTokenContent($tokens, $group['start'], $group['end']);
        }

        $newContent = implode($separator, $blocks);

        $fixer->beginChangeset();

        $fixer->replaceToken($regionStart, $newContent);

        for ($i = $regionStart + 1; $i <= $regionEnd; ++$i) {
            $fixer->replaceToken($i, '');
        }

        $fixer->endChangeset();
    }

    /**
     * @param array<int, array<string, mixed>> $tokens
     * @param list<AttributeInfo>              $expected
     */
    private function fixIntraGroupOrder(
        File $phpcsFile,
        array $tokens,
        int $opener,
        int $closer,
        array $expected,
    ): void {
        $fixer = $phpcsFile->fixer;

        $blocks = [];

        foreach ($expected as $attr) {
            $blocks[] = $this->getTokenContent($tokens, $attr['start'], $attr['end']);
        }

        $newContent = '#[' . implode(', ', $blocks) . ']';

        $fixer->beginChangeset();

        $fixer->replaceToken($opener, $newContent);

        for ($i = $opener + 1; $i <= $closer; ++$i) {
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

    /** @param array<int, array<string, mixed>> $tokens */
    private function hasPrecedingAttributeGroup(array $tokens, int $stackPtr): bool
    {
        $ptr = $stackPtr - 1;

        while ($ptr >= 0 && $tokens[$ptr]['code'] === T_WHITESPACE) {
            --$ptr;
        }

        return $ptr >= 0 && $tokens[$ptr]['code'] === T_ATTRIBUTE_END;
    }

    /**
     * PHP 8 tokenizes `ORM\Entity` as a single T_NAME_QUALIFIED token and
     * `\Foo\Bar` as T_NAME_FULLY_QUALIFIED; PHPCS 4 keeps those tokens
     * instead of splitting them into T_STRING / T_NS_SEPARATOR.
     *
     * @param array<int, array<string, mixed>> $tokens
     */
    private function isNameToken(array $tokens, int $ptr): bool
    {
        return in_array(
            $tokens[$ptr]['code'],
            [T_STRING, T_NS_SEPARATOR, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE],
            true,
        );
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): int
    {
        /** @var array<int, array<string, mixed>> $tokens */
        $tokens = $phpcsFile->getTokens();

        // Skip if this is not the first attribute group in a sequence.
        if ($this->hasPrecedingAttributeGroup($tokens, $stackPtr)) {
            return $stackPtr + 1;
        }

        $groups = $this->collectConsecutiveGroups($tokens, $stackPtr);

        if (count($groups) <= 1) {
            // Single group — check intra-group ordering instead.
            $this->checkIntraGroupOrder($phpcsFile, $tokens, $stackPtr);

            return $stackPtr + 1;
        }

        $expected = $groups;

        usort(
            $expected,
            /**
             * @param AttributeInfo $a
             * @param AttributeInfo $b
             */
            static fn (array $a, array $b): int => strtolower($a['name']) <=> strtolower($b['name']),
        );

        $isCorrect = true;

        for ($i = 0, $count = count($groups); $i < $count; ++$i) {
            if ($groups[$i]['name'] !== $expected[$i]['name']) {
                $isCorrect = false;

                break;
            }
        }

        if ($isCorrect) {
            // Groups are sorted — still check within each group.
            foreach ($groups as $group) {
                $this->checkIntraGroupOrder($phpcsFile, $tokens, $group['start']);
            }

            return $stackPtr + 1;
        }

        $fix = $phpcsFile->addFixableError(
            sprintf(
                'Attribute #[%s] is out of order. Expected #[%s] at this position.',
                $groups[$i]['name'],
                $expected[$i]['name'],
            ),
            $groups[$i]['start'],
            self::CODE_INCORRECT_ORDER,
        );

        if ($fix) {
            $this->fixGroupOrder($phpcsFile, $tokens, $groups, $expected);
        }

        return $stackPtr + 1;
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_ATTRIBUTE];
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function resolveAttributeName(array $tokens, int $from): string
    {
        $ptr = $from;

        while (($tokens[$ptr] ?? null) !== null && $tokens[$ptr]['code'] === T_WHITESPACE) {
            ++$ptr;
        }

        $name = '';

        while (($tokens[$ptr] ?? null) !== null && $this->isNameToken($tokens, $ptr)) {
            $content = $tokens[$ptr]['content'];
            assert(is_string($content));

            $name .= $content;
            ++$ptr;
        }

        return $name;
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function resolveGroupName(array $tokens, int $opener): string
    {
        return $this->resolveAttributeName($tokens, $opener + 1);
    }
}
