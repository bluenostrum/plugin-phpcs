<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Configuration;

use Bluenostrum\Sniffs\Configuration\ConfigurationGuardSniff;
use PHP_CodeSniffer\Ruleset;

/** A ruleset that asks the guard sniff for its tokens itself, outside populateTokenListeners(). */
final class CallingRuleset extends Ruleset
{
    /** @return array<int|string> */
    public function tokens(): array
    {
        return new ConfigurationGuardSniff()->register();
    }
}
