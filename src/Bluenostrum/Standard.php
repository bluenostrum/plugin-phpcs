<?php

declare(strict_types=1);

namespace Bluenostrum;

/**
 * Where the Bluenostrum standard lives: the ruleset.xml beside this class, which a project's
 * configuration refers to by path.
 */
final readonly class Standard
{
    public const string RULESET = __DIR__ . '/ruleset.xml';
}
