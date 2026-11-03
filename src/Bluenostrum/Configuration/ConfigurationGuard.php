<?php

declare(strict_types=1);

namespace Bluenostrum\Configuration;

use PHP_CodeSniffer\Exceptions\DeepExitException;
use PHP_CodeSniffer\Ruleset;
use PHP_CodeSniffer\Util\ExitCode;
use RuntimeException;

use function getcwd;
use function implode;
use function sprintf;

use const PHP_EOL;

/**
 * Stops PHP_CodeSniffer before it checks a file when the configuration it runs with is weaker than
 * the Bluenostrum standard alone: ConfigurationAudit compares the ruleset and config the run's
 * standards give, its phpcs.xml.dist among them, against those the standard alone gives, both
 * ConfigurationReference, for the project in the directory PHP_CodeSniffer runs from. What the
 * command line adds, its options and paths, belongs to the run, and is plugin-captainhook's
 * doctor to refuse in the scripts and pipelines.
 *
 * ConfigurationGuardSniff runs it when PHP_CodeSniffer registers the sniff, once the whole ruleset
 * is read and before any file is: the run stops with PHP_CodeSniffer's process error however the
 * configuration excludes files, so a run that would check nothing stops too.
 */
final readonly class ConfigurationGuard
{
    /**
     * Checks the ruleset a run registers the guard in; one built here, as a reference, is left
     * alone.
     *
     * @throws DeepExitException when the configuration is weaker, or cannot be checked.
     */
    public static function check(Ruleset $ruleset): void
    {
        try {
            $weakenings = ConfigurationReference::builtHere($ruleset) ? [] : self::weakenings($ruleset);
        } catch (RuntimeException $runtimeException) {
            throw self::failure(
                sprintf('ConfigurationGuard cannot check the configuration: %s', $runtimeException->getMessage()),
                $runtimeException,
            );
        }

        if ($weakenings === []) {
            return;
        }

        throw self::failure(
            "The PHP_CodeSniffer configuration is weaker than bluenostrum/plugin-phpcs's:" . PHP_EOL
            . ' - ' . implode(PHP_EOL . ' - ', $weakenings),
        );
    }

    private static function failure(string $message, RuntimeException|null $previous = null): DeepExitException
    {
        return new DeepExitException('ERROR: ' . $message . PHP_EOL . PHP_EOL, ExitCode::PROCESS_ERROR, $previous);
    }

    /**
     * How the configuration the run reads is weaker than the standard alone, for the project in
     * the directory PHP_CodeSniffer runs from.
     *
     * @return list<string>
     */
    private static function weakenings(Ruleset $ruleset): array
    {
        return new ConfigurationAudit(ConfigurationReference::standard())
            ->weakenings(ConfigurationReference::configured($ruleset), (string) getcwd());
    }
}
