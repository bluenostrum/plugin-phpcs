<?php

declare(strict_types=1);

namespace Bluenostrum\Configuration;

use PHP_CodeSniffer\Config;
use PHP_CodeSniffer\Ruleset;

use function array_diff;
use function array_diff_key;
use function array_flip;
use function array_key_exists;
use function array_keys;
use function array_slice;
use function count;
use function implode;
use function in_array;
use function is_array;
use function is_int;
use function sprintf;
use function str_starts_with;
use function strlen;
use function substr;

use const PHP_INT_MAX;

/**
 * Compares the ruleset and config a project's configuration gives PHP_CodeSniffer against the
 * Bluenostrum standard alone, and returns one message per way it is weaker: a sniff of the
 * standard left out, run with other properties or a lower severity; a setting that hides
 * findings, narrows the files or keeps findings from failing the run; a project path left
 * unchecked; or exclusions that leave a code, or every file, out of all of a project path.
 *
 * @internal Not part of the package's API.
 */
final readonly class ConfigurationAudit
{
    /** The config settings that, set, keep findings from failing the run. */
    private const array EXIT_SETTINGS = [
        'ignore_errors_on_exit',
        'ignore_warnings_on_exit',
        'ignore_non_auto_fixable_on_exit',
    ];

    /** The values of a config setting PHP_CodeSniffer reads as off: none, and those PHP casts to false. */
    private const array UNSET_VALUES = [null, '', '0'];

    /** The severity PHP_CodeSniffer gives a message whose codes set none. */
    private const int DEFAULT_SEVERITY = 5;

    public function __construct(private ConfigurationReference $reference)
    {
    }

    /** @return array<mixed> the value when it is an array, else none */
    private function arrayOf(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** @return list<string> */
    private function exitMessages(): array
    {
        $messages = [];

        foreach (self::EXIT_SETTINGS as $setting) {
            if (in_array(Config::getConfigData($setting), self::UNSET_VALUES, true)) {
                continue;
            }

            $messages[] = sprintf('%s is set, so findings no longer fail the run: unset it.', $setting);
        }

        return $messages;
    }

    /** @return list<string> */
    private function extensionMessages(Config $configured): array
    {
        $missing = array_keys(array_diff_key($this->reference->config->extensions, $configured->extensions));

        if ($missing === []) {
            return [];
        }

        return [
            sprintf(
                '<arg name="extensions"> leaves out the %s files the Bluenostrum standard checks: keep them.',
                implode(', ', $missing),
            ),
        ];
    }

    /**
     * One message per project path holding files to check that no <file> entry covers.
     *
     * @param list<string> $paths
     *
     * @return list<string>
     */
    private function fileMessages(ConfigurationReference $configured, array $paths, string $root): array
    {
        $messages = [];

        foreach ($paths as $path) {
            if (CoverageAudit::checkedFrom($configured->config, $path) !== null) {
                continue;
            }

            if (CoverageAudit::files($path, $path, $this->reference) === []) {
                continue;
            }

            $messages[] = sprintf(
                'The configuration does not check %1$s: add <file>%1$s</file>.',
                self::relative($path, $root),
            );
        }

        return $messages;
    }

    private function intOrNull(mixed $value): int|null
    {
        return is_int($value) ? $value : null;
    }

    /**
     * True when a setting holds a value: PHP_CodeSniffer documents Config::$filter as a string,
     * which is null until a filter is set.
     */
    private function isSet(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }

    /** @return list<string> */
    private function narrowingMessages(Config $configured): array
    {
        $messages = [];

        if ($configured->sniffs !== []) {
            $messages[] = sprintf('<arg name="sniffs"> runs only %s: drop it.', self::summary($configured->sniffs));
        }

        if ($configured->exclude !== []) {
            $messages[] = sprintf('<arg name="exclude"> leaves out %s: drop it.', self::summary($configured->exclude));
        }

        if ($this->isSet($configured->filter)) {
            $messages[] = '<arg name="filter"> narrows the files the run checks: drop it.';
        }

        if ($configured->local) {
            $messages[] = '<arg value="l"> checks only the files directly in each directory: drop it.';
        }

        return $messages;
    }

    /**
     * The properties the ruleset gives a sniff, by name, as the ruleset holds them: value and scope,
     * in the order the rulesets set them, the standard's first.
     *
     * @return array<mixed>
     */
    private function properties(Ruleset $ruleset, string $code): array
    {
        return $this->arrayOf($this->rule($ruleset, $code)['properties'] ?? null);
    }

    /**
     * The sniffs of the standard the configuration gives other properties. A sniff excluded from
     * the run keeps the properties the rulesets give it, so excluding one adds nothing here.
     *
     * @return list<string>
     */
    private function propertyMessages(ConfigurationReference $configured): array
    {
        $changed = [];

        foreach ($this->reference->codes() as $code) {
            $standard = $this->properties($this->reference->ruleset, $code);

            if ($this->properties($configured->ruleset, $code) === $standard) {
                continue;
            }

            $changed[] = $code;
        }

        if ($changed === []) {
            return [];
        }

        return [
            sprintf(
                '%d of the sniffs the Bluenostrum standard runs have other properties here, among them %s:'
                . ' keep the properties the standard gives them.',
                count($changed),
                self::summary($changed),
            ),
        ];
    }

    /** The path relative to $root, as a <file> entry names it; a path outside $root as it is. */
    public static function relative(string $path, string $root): string
    {
        return str_starts_with($path, $root . '/') ? substr($path, strlen($root) + 1) : $path;
    }

    /**
     * The settings a ruleset gives a code: its severity, type, message and properties.
     *
     * @return array<mixed>
     */
    private function rule(Ruleset $ruleset, string $code): array
    {
        return $this->arrayOf($ruleset->ruleset[$code] ?? null);
    }

    /** @return list<string> */
    private function settingMessages(Config $configured): array
    {
        $messages = [];

        $settings = [
            'error'   => [$configured->errorSeverity, $this->reference->config->errorSeverity],
            'warning' => [$configured->warningSeverity, $this->reference->config->warningSeverity],
        ];

        foreach ($settings as $kind => [$shown, $standard]) {
            if ($this->threshold($shown) <= $this->threshold($standard)) {
                continue;
            }

            $messages[] = sprintf(
                'The configuration hides %1$s, where the Bluenostrum standard shows %2$ss of severity %3$d and above:'
                . ' drop <arg name="severity">, <arg name="%2$s-severity"> and <arg value="n">.',
                $shown === 0 ? sprintf('every %s', $kind) : sprintf('%ss of severity below %d', $kind, $shown),
                $kind,
                $standard,
            );
        }

        return [
            ...$messages,
            ...$this->narrowingMessages($configured),
            ...$this->exitMessages(),
            ...$this->extensionMessages($configured),
        ];
    }

    /**
     * The severity the ruleset gives the code: that of the most specific code in its chain that
     * sets one, as PHP_CodeSniffer reads it, or the default.
     */
    private function severity(Ruleset $ruleset, string $code): int
    {
        foreach (MessageCode::chain($code) as $candidate) {
            $severity = $this->intOrNull($this->rule($ruleset, $candidate)['severity'] ?? null);

            if ($severity !== null) {
                return $severity;
            }
        }

        return self::DEFAULT_SEVERITY;
    }

    /**
     * The codes of the standard the configuration gives a lower severity: those it sets one for,
     * the standard's own among them, since the configuration reads the standard.
     *
     * @return list<string>
     */
    private function severityMessages(ConfigurationReference $configured): array
    {
        $sniffs = array_flip($this->reference->codes());

        $lowered = [];

        foreach (array_keys($configured->ruleset->ruleset) as $code) {
            $sniff = MessageCode::sniff($code);

            if ($sniff === null || ! array_key_exists($sniff, $sniffs)) {
                continue;
            }

            if ($this->severity($configured->ruleset, $code) >= $this->severity($this->reference->ruleset, $code)) {
                continue;
            }

            $lowered[] = $code;
        }

        if ($lowered === []) {
            return [];
        }

        return [
            sprintf(
                '%d of the codes of the Bluenostrum standard have a lower severity here, among them %s:'
                . ' keep their severity, and exclude a code only for the files that need it.',
                count($lowered),
                self::summary($lowered),
            ),
        ];
    }

    /** @return list<string> */
    private function sniffMessages(ConfigurationReference $configured): array
    {
        $missing = array_diff($this->reference->codes(), $configured->codes());

        if ($missing === []) {
            return [];
        }

        return [
            sprintf(
                '%d of the sniffs the Bluenostrum standard runs do not run here, among them %s:'
                . ' scope a sniff with <exclude-pattern> rather than excluding it.',
                count($missing),
                self::summary($missing),
            ),
        ];
    }

    /** @param array<array-key, string> $codes */
    public static function summary(array $codes): string
    {
        return implode(', ', array_slice($codes, 0, 3));
    }

    /**
     * The lowest severity a message must have to be shown: PHP_CodeSniffer shows none at 0.
     */
    private function threshold(int $severity): int
    {
        return $severity === 0 ? PHP_INT_MAX : $severity;
    }

    /**
     * One message per way the configuration is weaker than the standard alone, for the project
     * at $root.
     *
     * @return list<string>
     */
    public function weakenings(ConfigurationReference $configured, string $root): array
    {
        $paths = ProjectPaths::existing($root);

        return [
            ...$this->sniffMessages($configured),
            ...$this->propertyMessages($configured),
            ...$this->severityMessages($configured),
            ...$this->settingMessages($configured->config),
            ...$this->fileMessages($configured, $paths, $root),
            ...new CoverageAudit($this->reference, $configured)->messages($paths, $root),
        ];
    }
}
