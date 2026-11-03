<?php

declare(strict_types=1);

namespace Bluenostrum\Configuration;

use PHP_CodeSniffer\Config;
use PHP_CodeSniffer\Ruleset;
use PHP_CodeSniffer\Util\Common;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;

use function array_key_exists;
use function array_keys;
use function array_map;
use function dirname;
use function implode;

/**
 * A ruleset with the config it was built from, on PHP_CodeSniffer's defaults and the machine's
 * CodeSniffer.conf and without the command line: the standards a run reads, its phpcs.xml.dist
 * among them, or the Bluenostrum standard alone. Built in the same process.
 *
 * @internal Not part of the package's API.
 */
final readonly class ConfigurationReference
{
    /**
     * The option the config of a ruleset built here carries, so its guard stays out of it. A run
     * cannot pass it: PHP_CodeSniffer stops at an option it does not know, from the command line
     * or a ruleset's <arg>; this config lets it through.
     */
    private const string BUILT_HERE = 'bluenostrum-configuration-reference';

    private function __construct(
        public Ruleset $ruleset,
        public Config $config,
    ) {
    }

    /**
     * The ruleset and config of the standards, built without the constructor of Config, which
     * would read the command line and STDIN.
     *
     * @param array<string> $standards
     */
    private static function build(array $standards): self
    {
        $config                  = new ReflectionClass(Config::class)->newInstanceWithoutConstructor();
        $config->dieOnUnknownArg = false;
        $config->restoreDefaults();
        $config->setCommandLineValues(['--' . self::BUILT_HERE, '--standard=' . implode(',', $standards)]);

        return new self(new Ruleset($config), $config);
    }

    /** True when the ruleset was built here, as a reference, rather than for the run. */
    public static function builtHere(Ruleset $ruleset): bool
    {
        return array_key_exists(self::BUILT_HERE, self::config($ruleset)->unknown);
    }

    /**
     * The sniff codes the ruleset runs, Bluenostrum.Enums.EnumCaseUppercase. Read from the
     * registered classes, since Ruleset::$sniffCodes fills in only as the sniffs register.
     *
     * @return list<string>
     */
    public function codes(): array
    {
        return array_map(Common::getSniffCode(...), array_keys($this->ruleset->sniffs));
    }

    /** The config the ruleset was built from, which Ruleset keeps to itself. */
    private static function config(Ruleset $ruleset): Config
    {
        $config = new ReflectionProperty(Ruleset::class, 'config')->getValue($ruleset);

        if (! $config instanceof Config) {
            throw new RuntimeException('The ruleset holds no PHP_CodeSniffer config to check.');
        }

        return $config;
    }

    /**
     * What the configuration of the run holds: the standards the running ruleset was read from,
     * rebuilt without the command line, whose options and paths belong to the run.
     */
    public static function configured(Ruleset $running): self
    {
        return self::build(self::config($running)->standards);
    }

    /** The Bluenostrum standard alone. */
    public static function standard(): self
    {
        return self::build([dirname(__DIR__)]);
    }
}
