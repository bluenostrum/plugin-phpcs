<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Classes;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

use function assert;
use function count;
use function implode;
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

    /** @param array<int, array<string, mixed>> $tokens */
    private function checkIntraGroupOrder(File $phpcsFile, array $tokens, int $opener): void
    {
        $closer = $tokens[$opener]['attribute_closer'];
        assert(is_int($closer));

        $attributes = $this->collectIntraGroupAttributes($phpcsFile, $tokens, $opener, $closer);
        $expected   = $this->sortByName($attributes);
        $i          = $this->findFirstMismatch($attributes, $expected);

        if ($i === null) {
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
     * Collects the attribute groups that follow each other, separated by
     * whitespace only, starting at the given group.
     *
     * @param array<int, array<string, mixed>> $tokens
     *
     * @return list<AttributeInfo>
     */
    private function collectConsecutiveGroups(File $phpcsFile, array $tokens, int $firstOpener): array
    {
        $groups = [];
        $ptr    = $firstOpener;

        do {
            $closer = $tokens[$ptr]['attribute_closer'];
            assert(is_int($closer));

            $namePtr = $phpcsFile->findNext(self::NAME_TOKENS, $ptr, $closer);
            assert($namePtr !== false);

            $name = $tokens[$namePtr]['content'];
            assert(is_string($name));

            $groups[] = [
                'name'  => $name,
                'start' => $ptr,
                'end'   => $closer,
            ];

            $ptr = $phpcsFile->findNext(T_WHITESPACE, $closer + 1, null, true);
        } while ($ptr !== false && $tokens[$ptr]['code'] === T_ATTRIBUTE);

        return $groups;
    }

    /**
     * Collects the attributes of one group; each attribute runs from its name
     * to the token before the next top-level comma or the group closer.
     *
     * @param array<int, array<string, mixed>> $tokens
     *
     * @return list<AttributeInfo>
     */
    private function collectIntraGroupAttributes(File $phpcsFile, array $tokens, int $opener, int $closer): array
    {
        $attributes = [];
        $ptr        = $opener;

        while (($ptr = $phpcsFile->findNext(self::NAME_TOKENS, $ptr, $closer)) !== false) {
            $start = $ptr;
            $name  = $tokens[$ptr]['content'];
            assert(is_string($name));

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
     *
     * @param array<int, array<string, mixed>> $tokens
     */
    private function findAttributeBoundary(array $tokens, int $ptr, int $closer): int
    {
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

        return $ptr;
    }

    /**
     * Returns the position of the first attribute whose name differs from the
     * expected order, or null when the order is correct.
     *
     * @param list<AttributeInfo> $actual
     * @param list<AttributeInfo> $expected
     */
    private function findFirstMismatch(array $actual, array $expected): int|null
    {
        foreach ($actual as $i => $attribute) {
            if ($attribute['name'] !== $expected[$i]['name']) {
                return $i;
            }
        }

        return null;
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
    private function hasPrecedingAttributeGroup(File $phpcsFile, array $tokens, int $stackPtr): bool
    {
        $previous = $phpcsFile->findPrevious(T_WHITESPACE, $stackPtr - 1, null, true);

        return $previous !== false && $tokens[$previous]['code'] === T_ATTRIBUTE_END;
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): void
    {
        /** @var array<int, array<string, mixed>> $tokens */
        $tokens = $phpcsFile->getTokens();

        // Skip if this is not the first attribute group in a sequence.
        if ($this->hasPrecedingAttributeGroup($phpcsFile, $tokens, $stackPtr)) {
            return;
        }

        $groups   = $this->collectConsecutiveGroups($phpcsFile, $tokens, $stackPtr);
        $expected = $this->sortByName($groups);
        $i        = $this->findFirstMismatch($groups, $expected);

        if ($i === null) {
            // Groups are sorted — still check within each group.
            foreach ($groups as $group) {
                $this->checkIntraGroupOrder($phpcsFile, $tokens, $group['start']);
            }

            return;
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
