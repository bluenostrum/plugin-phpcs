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
use function count;
use function implode;
use function max;
use function sprintf;
use function strtolower;
use function usort;

use const T_ATTRIBUTE;
use const T_ATTRIBUTE_END;
use const T_COMMA;
use const T_NAME_FULLY_QUALIFIED;
use const T_NAME_QUALIFIED;
use const T_NAME_RELATIVE;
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

    /**
     * PHP 8 tokenizes `ORM\Entity` as a single T_NAME_QUALIFIED token and
     * `\Foo\Bar` as T_NAME_FULLY_QUALIFIED; PHPCS 4 keeps those tokens
     * instead of splitting them into T_STRING / T_NS_SEPARATOR, so an
     * attribute name is always a single token.
     */
    private const array NAME_TOKENS = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE];

    private function checkIntraGroupOrder(File $phpcsFile, TokenStack $tokens, int $opener): void
    {
        $closer = $tokens->pointer($opener, 'attribute_closer');

        $attributes = $this->collectIntraGroupAttributes($phpcsFile, $tokens, $opener, $closer);
        $expected   = $this->sortByName($attributes);
        $mismatch   = $this->findFirstMismatch($attributes, $expected);

        if ($mismatch === null) {
            return;
        }

        [$found, $wanted] = $mismatch;

        $fix = $phpcsFile->addFixableError(
            sprintf(
                'Attribute %s is out of order. Expected %s at this position.',
                $found['name'],
                $wanted['name'],
            ),
            $found['start'],
            self::CODE_INCORRECT_ORDER,
        );

        if (! $fix) {
            return;
        }

        $this->fixIntraGroupOrder($phpcsFile, $tokens, $opener, $closer, $expected);
    }

    /**
     * Collects the attribute groups that follow each other, separated by
     * whitespace only, starting at the given group.
     *
     * @return list<AttributeInfo>
     */
    private function collectConsecutiveGroups(File $phpcsFile, TokenStack $tokens, int $firstOpener): array
    {
        $groups = [];
        $ptr    = $firstOpener;

        do {
            $closer = $tokens->pointer($ptr, 'attribute_closer');

            $namePtr = $phpcsFile->findNext(self::NAME_TOKENS, $ptr, $closer);
            assert($namePtr !== false);

            $groups[] = [
                'name'  => $tokens->content($namePtr),
                'start' => $ptr,
                'end'   => $closer,
            ];

            $ptr = $phpcsFile->findNext(T_WHITESPACE, $closer + 1, null, true);
        } while ($ptr !== false && $tokens->code($ptr) === T_ATTRIBUTE);

        return $groups;
    }

    /**
     * Collects the attributes of one group; each attribute runs from its name
     * to the token before the next top-level comma or the group closer.
     *
     * @return list<AttributeInfo>
     */
    private function collectIntraGroupAttributes(File $phpcsFile, TokenStack $tokens, int $opener, int $closer): array
    {
        $attributes = [];
        $ptr        = $opener;

        while (($ptr = $phpcsFile->findNext(self::NAME_TOKENS, $ptr, $closer)) !== false) {
            $start = $ptr;
            $name  = $tokens->content($ptr);

            $ptr = $this->findAttributeBoundary($tokens, $ptr, $closer);

            $attributes[] = [
                'name'  => $name,
                'start' => $start,
                'end'   => $ptr - 1,
            ];
        }

        return $attributes;
    }

    /**
     * Returns the position of the top-level comma that ends the attribute
     * starting at the given token, or the group closer when it is the last one.
     */
    private function findAttributeBoundary(TokenStack $tokens, int $ptr, int $closer): int
    {
        $depth = 0;

        while ($ptr < $closer) {
            if ($tokens->code($ptr) === T_COMMA && $depth === 0) {
                break;
            }

            $content = $tokens->content($ptr);

            if ($content === '(') {
                ++$depth;
            }

            if ($content === ')') {
                --$depth;
            }

            ++$ptr;
        }

        return $ptr;
    }

    /**
     * Returns the first attribute whose name differs from the expected order,
     * paired with the attribute expected in its place, or null when the order
     * is correct.
     *
     * @param list<AttributeInfo> $actual
     * @param list<AttributeInfo> $expected
     *
     * @return array{AttributeInfo, AttributeInfo}|null
     */
    private function findFirstMismatch(array $actual, array $expected): array|null
    {
        $pairs = array_map(
            /**
             * @param AttributeInfo $found
             * @param AttributeInfo $wanted
             *
             * @return array{AttributeInfo, AttributeInfo}
             */
            static fn (array $found, array $wanted): array => [$found, $wanted],
            $actual,
            $expected,
        );

        foreach ($pairs as [$found, $wanted]) {
            if ($found['name'] !== $wanted['name']) {
                return [$found, $wanted];
            }
        }

        return null;
    }

    /**
     * @param list<AttributeInfo> $actual
     * @param list<AttributeInfo> $expected
     */
    private function fixGroupOrder(File $phpcsFile, TokenStack $tokens, array $actual, array $expected): void
    {
        // Groups can only be out of order when there are at least two of them,
        // in source order: the region runs from the first to the last.
        assert(count($actual) >= 2);

        $fixer = $phpcsFile->fixer;

        $regionStart = $actual[0]['start'];
        $regionEnd   = max(array_column($actual, 'end'));

        // Capture the whitespace between first two groups as the separator.
        $separator = $tokens->contentBetween($actual[0]['end'] + 1, $actual[1]['start'] - 1);

        $blocks = [];

        foreach ($expected as $group) {
            $blocks[] = $tokens->contentBetween($group['start'], $group['end']);
        }

        $newContent = implode($separator, $blocks);

        $fixer->beginChangeset();

        $fixer->replaceToken($regionStart, $newContent);

        for ($i = $regionStart + 1; $i <= $regionEnd; ++$i) {
            $fixer->replaceToken($i, '');
        }

        $fixer->endChangeset();
    }

    /** @param list<AttributeInfo> $expected */
    private function fixIntraGroupOrder(
        File $phpcsFile,
        TokenStack $tokens,
        int $opener,
        int $closer,
        array $expected,
    ): void {
        $fixer = $phpcsFile->fixer;

        $blocks = [];

        foreach ($expected as $attr) {
            $blocks[] = $tokens->contentBetween($attr['start'], $attr['end']);
        }

        $newContent = '#[' . implode(', ', $blocks) . ']';

        $fixer->beginChangeset();

        $fixer->replaceToken($opener, $newContent);

        for ($i = $opener + 1; $i <= $closer; ++$i) {
            $fixer->replaceToken($i, '');
        }

        $fixer->endChangeset();
    }

    private function hasPrecedingAttributeGroup(File $phpcsFile, TokenStack $tokens, int $stackPtr): bool
    {
        $previous = $phpcsFile->findPrevious(T_WHITESPACE, $stackPtr - 1, null, true);

        return $previous !== false && $tokens->code($previous) === T_ATTRIBUTE_END;
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): void
    {
        $tokens = TokenStack::fromFile($phpcsFile);

        // Skip if this is not the first attribute group in a sequence.
        if ($this->hasPrecedingAttributeGroup($phpcsFile, $tokens, $stackPtr)) {
            return;
        }

        $groups   = $this->collectConsecutiveGroups($phpcsFile, $tokens, $stackPtr);
        $expected = $this->sortByName($groups);
        $mismatch = $this->findFirstMismatch($groups, $expected);

        if ($mismatch === null) {
            // Groups are sorted — still check within each group.
            foreach ($groups as $group) {
                $this->checkIntraGroupOrder($phpcsFile, $tokens, $group['start']);
            }

            return;
        }

        [$found, $wanted] = $mismatch;

        $fix = $phpcsFile->addFixableError(
            sprintf(
                'Attribute #[%s] is out of order. Expected #[%s] at this position.',
                $found['name'],
                $wanted['name'],
            ),
            $found['start'],
            self::CODE_INCORRECT_ORDER,
        );

        if (! $fix) {
            return;
        }

        $this->fixGroupOrder($phpcsFile, $tokens, $groups, $expected);
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_ATTRIBUTE];
    }

    /**
     * @param list<AttributeInfo> $attributes
     *
     * @return list<AttributeInfo>
     */
    private function sortByName(array $attributes): array
    {
        usort(
            $attributes,
            /**
             * @param AttributeInfo $a
             * @param AttributeInfo $b
             */
            static fn (array $a, array $b): int => strtolower($a['name']) <=> strtolower($b['name']),
        );

        return $attributes;
    }
}
