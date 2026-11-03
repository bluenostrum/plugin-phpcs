<?php

declare(strict_types=1);

namespace Bluenostrum\Configuration;

use RuntimeException;

use function implode;
use function sprintf;

/**
 * Thrown by Settings::of() when the project's composer.json would weaken the standard, with every
 * problem at once, one line each with its fix. The phpcs command reports it and runs nothing.
 */
final class InvalidSettings extends RuntimeException
{
    /** @param non-empty-list<string> $problems */
    public static function of(string $file, array $problems): self
    {
        return new self(sprintf(
            "%s weakens the PHP_CodeSniffer configuration:\n- %s",
            $file,
            implode("\n- ", $problems),
        ));
    }
}
