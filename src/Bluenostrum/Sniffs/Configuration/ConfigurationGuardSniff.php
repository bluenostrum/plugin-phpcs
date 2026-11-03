<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Configuration;

use Bluenostrum\Configuration\ConfigurationGuard;
use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Ruleset;
use PHP_CodeSniffer\Sniffs\Sniff;

use function debug_backtrace;

use const DEBUG_BACKTRACE_PROVIDE_OBJECT;

/**
 * Runs ConfigurationGuard on the ruleset that registers it, and listens for no token.
 *
 * PHP_CodeSniffer calls register() from Ruleset::populateTokenListeners(), once every ruleset is
 * read, so the guard sees the whole configuration and stops the run before any file is checked;
 * an exclusion or a severity cannot keep it from running, only leaving the sniff out of the run.
 */
final class ConfigurationGuardSniff implements Sniff
{
    /**
     * The ruleset registering the sniff, from the frame of Ruleset::populateTokenListeners() that
     * calls register(), or null when PHP_CodeSniffer does not register it.
     */
    private function caller(): Ruleset|null
    {
        $frame = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT)[2] ?? null;

        if ($frame === null || $frame['function'] !== 'populateTokenListeners') {
            return null;
        }

        $object = $frame['object'] ?? null;

        return $object instanceof Ruleset ? $object : null;
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): void
    {
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        $ruleset = $this->caller();

        if ($ruleset instanceof Ruleset) {
            ConfigurationGuard::check($ruleset);
        }

        return [];
    }
}
