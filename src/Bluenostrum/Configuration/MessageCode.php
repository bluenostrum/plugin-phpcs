<?php

declare(strict_types=1);

namespace Bluenostrum\Configuration;

use function array_slice;
use function count;
use function explode;
use function implode;

/**
 * PHP_CodeSniffer's codes: a standard, Generic; a category, Generic.Files; a sniff,
 * Generic.Files.LineLength; and a message, Generic.Files.LineLength.TooLong.
 *
 * @internal Not part of the package's API.
 */
final readonly class MessageCode
{
    /**
     * The code and the codes above it, most specific first, in the order PHP_CodeSniffer reads a
     * message's settings: Generic.Files.LineLength.TooLong, Generic.Files.LineLength,
     * Generic.Files, Generic.
     *
     * @return list<string>
     */
    public static function chain(string $code): array
    {
        $parts = explode('.', $code);

        $chain = [];

        for ($length = count($parts); $length > 0; --$length) {
            $chain[] = implode('.', array_slice($parts, 0, $length));
        }

        return $chain;
    }

    /**
     * The sniff a sniff or message code belongs to, or null for a standard, a category or another
     * key: PHP turns a global exclusion's numeric pattern, "2024", into an int key.
     */
    public static function sniff(int|string $code): string|null
    {
        $parts = explode('.', (string) $code);

        return count($parts) < 3 ? null : implode('.', array_slice($parts, 0, 3));
    }
}
