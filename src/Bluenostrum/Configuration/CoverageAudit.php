<?php

declare(strict_types=1);

namespace Bluenostrum\Configuration;

use FilesystemIterator;
use PHP_CodeSniffer\Config;
use PHP_CodeSniffer\Filters\Filter;
use PHP_CodeSniffer\Ruleset;
use RecursiveArrayIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function array_any;
use function array_flip;
use function array_key_exists;
use function array_keys;
use function array_map;
use function count;
use function in_array;
use function is_array;
use function is_dir;
use function iterator_to_array;
use function ksort;
use function preg_match;
use function sprintf;
use function str_replace;
use function str_starts_with;

use const SORT_STRING;

/**
 * Judges exclusions on the files of each project path, the way PHP_CodeSniffer applies them: the
 * files its own Filter lets through, then each sniff's patterns and each message's, matched as
 * PHP_CodeSniffer matches them. Reports the exclusions that leave every file of a path, or a code
 * of the Bluenostrum standard, out of all of a path, beyond what the standard leaves out itself.
 *
 * @internal Not part of the package's API.
 */
final readonly class CoverageAudit
{
    public function __construct(
        private ConfigurationReference $reference,
        private ConfigurationReference $configured,
    ) {
    }

    /** The entry of the config's files the path is or lies in, or null when none is. */
    public static function checkedFrom(Config $config, string $path): string|null
    {
        foreach ($config->files as $file) {
            if ($path === $file || str_starts_with($path, $file . '/')) {
                return $file;
            }
        }

        return null;
    }

    /**
     * The codes to judge, each with its sniff: every sniff of the standard, then every message of
     * one that the configuration gives patterns of its own.
     *
     * @return array<string, string>
     */
    private function codes(): array
    {
        $codes = [];

        $patterns = [
            ...array_keys($this->configured->ruleset->ignorePatterns),
            ...array_keys($this->configured->ruleset->includePatterns),
        ];

        foreach ($this->reference->codes() as $sniff) {
            $codes[$sniff] = $sniff;
        }

        $known = array_flip($this->reference->codes());

        foreach ($patterns as $code) {
            $sniff = MessageCode::sniff($code);

            if ($sniff === null || ! array_key_exists($sniff, $known)) {
                continue;
            }

            $codes[$code] = $sniff;
        }

        return $codes;
    }

    /**
     * The files under the path the configuration lets PHP_CodeSniffer check: its extensions, its
     * global exclusions and --ignore, through PHP_CodeSniffer's own Filter, relative patterns
     * read against $basedir as a run reads them. Each file is keyed by its path, in their order.
     *
     * @return array<string>
     */
    public static function files(string $path, string $basedir, ConfigurationReference $configuration): array
    {
        $iterator = is_dir($path)
            ? new RecursiveDirectoryIterator(
                $path,
                RecursiveDirectoryIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS,
            )
            : new RecursiveArrayIterator([$path => $path]);

        $filter = new Filter($iterator, $basedir, $configuration->config, $configuration->ruleset);

        $files = array_map(
            static fn (mixed $file): string => $file instanceof SplFileInfo ? $file->getPathname() : $path,
            iterator_to_array(new RecursiveIteratorIterator($filter)),
        );

        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * True when the message is reported on the file as far as the patterns of its chain decide,
     * as File::addMessage() decides: an include pattern of a code includes the file when one of
     * them matches, an exclude pattern excludes it.
     */
    private function included(Ruleset $ruleset, string $code, string $path): bool
    {
        $included = null;

        foreach (MessageCode::chain($code) as $candidate) {
            $includes = $ruleset->includePatterns[$candidate] ?? null;

            if (is_array($includes)) {
                $included = $this->matches($includes, $path) || ($included ?? false);

                continue;
            }

            if ($this->matches($this->patterns($ruleset->ignorePatterns[$candidate] ?? null), $path)) {
                return false;
            }
        }

        return $included !== false;
    }

    /**
     * True when a pattern matches the path, as PHP_CodeSniffer matches a sniff's or a message's
     * pattern: "*" for any characters, case-insensitive, anywhere in the path.
     *
     * @param array<array-key, mixed> $patterns keyed by the pattern
     */
    private function matches(array $patterns, string $path): bool
    {
        return array_any(
            array_keys($patterns),
            static fn (int|string $pattern): bool => preg_match(
                '`' . str_replace('*', '.*', (string) $pattern) . '`i',
                $path,
            ) === 1,
        );
    }

    /**
     * One message per project path that the exclusions leave out whole, or leave codes of the
     * standard out of whole.
     *
     * @param list<string> $paths
     *
     * @return list<string>
     */
    public function messages(array $paths, string $root): array
    {
        $messages = [];

        $codes = $this->codes();

        foreach ($paths as $path) {
            $basedir = self::checkedFrom($this->configured->config, $path) ?? $path;

            $files = self::files($path, $basedir, $this->reference);

            if ($files === []) {
                continue;
            }

            $relative = ConfigurationAudit::relative($path, $root);

            $checked = self::files($path, $basedir, $this->configured);

            if ($checked === []) {
                $messages[] = sprintf(
                    'The configuration excludes all of %s: exclude only the files or directories that need it.',
                    $relative,
                );

                continue;
            }

            $off = $this->off($codes, $files, $checked);

            if ($off === []) {
                continue;
            }

            $messages[] = $this->offMessage($off, $relative);
        }

        return $messages;
    }

    /**
     * The codes the configuration reports on none of the checked files, where the standard alone
     * reports them on one of the files at least; a message only when its sniff is not off whole.
     *
     * @param array<string, string> $codes
     * @param array<string>         $files
     * @param array<string>         $checked
     *
     * @return list<string>
     */
    private function off(array $codes, array $files, array $checked): array
    {
        $off = [];

        foreach ($codes as $code => $sniff) {
            if (in_array($sniff, $off, true)) {
                continue;
            }

            if (
                ! $this->out($this->configured->ruleset, $code, $sniff, $files, $checked)
                || $this->out($this->reference->ruleset, $code, $sniff, $files, null)
            ) {
                continue;
            }

            $off[] = $code;
        }

        return $off;
    }

    /** @param non-empty-list<string> $off */
    private function offMessage(array $off, string $relative): string
    {
        if (count($off) === 1) {
            return sprintf(
                'The configuration switches %s off for all of %s: exclude it only for the files that need it.',
                $off[0],
                $relative,
            );
        }

        return sprintf(
            'The configuration switches %d codes off for all of %s, among them %s:'
            . ' exclude each only for the files that need it.',
            count($off),
            $relative,
            ConfigurationAudit::summary($off),
        );
    }

    /**
     * True when the ruleset reports the code on none of the files, or of those of them it checks.
     *
     * @param array<string>      $files
     * @param array<string>|null $checked
     */
    private function out(Ruleset $ruleset, string $code, string $sniff, array $files, array|null $checked): bool
    {
        foreach ($files as $file) {
            if ($checked !== null && ! array_key_exists($file, $checked)) {
                continue;
            }

            if ($this->reports($ruleset, $code, $sniff, $file)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The patterns of a code: an array keyed by the pattern, where a global exclusion holds its
     * type instead.
     *
     * @return array<array-key, mixed>
     */
    private function patterns(mixed $patterns): array
    {
        return is_array($patterns) ? $patterns : [];
    }

    /**
     * True when the ruleset lets the code be reported on the file: no exclude pattern of its sniff
     * keeps the sniff from running there, as File::process() decides, and the patterns of the
     * code's chain let the message through, as File::addMessage() decides.
     *
     * File::process() also keeps a sniff from a file its include patterns miss. Left out here, it
     * changes no verdict: a sniff's include patterns let its messages through wherever it runs, so
     * a message is off for all of a path only when its sniff is, and then it is not judged.
     */
    private function reports(Ruleset $ruleset, string $code, string $sniff, string $path): bool
    {
        if ($this->matches($this->patterns($ruleset->ignorePatterns[$sniff] ?? null), $path)) {
            return false;
        }

        return $this->included($ruleset, $code, $path);
    }
}
