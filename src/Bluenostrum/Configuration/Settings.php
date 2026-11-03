<?php

declare(strict_types=1);

namespace Bluenostrum\Configuration;

use function array_any;
use function array_is_list;
use function array_keys;
use function explode;
use function file_exists;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;
use function sprintf;
use function str_starts_with;
use function strpbrk;
use function substr;
use function trim;

/**
 * The exclusions of extra.bluenostrum.phpcs, refused with every problem at once when one would
 * weaken the standard: an exclusion names a reason and the paths it covers, each strictly inside
 * a path the run checks, and the sniffs it leaves out there, or none for every sniff. Nothing an
 * exclusion can say removes a sniff from a whole checked path.
 *
 * @internal Not part of the package's API; the phpcs command is.
 */
final class Settings
{
    public const string KEY = 'phpcs';

    private const string AT = 'extra.bluenostrum.' . self::KEY;

    private const array FIELDS = ['paths', 'sniffs', 'reason'];

    /** A sniff code: Standard.Category.Sniff. */
    private const string SNIFF = '/^[A-Z][A-Za-z0-9]*\.[A-Za-z0-9]+\.[A-Za-z0-9]+$/D';

    /** @var list<string> */
    private array $problems = [];

    private function __construct(
        private readonly Project $project,
    ) {
    }

    /**
     * The checked path $relative covers whole, itself or one below it, relative to the root; null
     * when it covers none.
     */
    private function covered(string $relative): string|null
    {
        foreach ($this->project->relativePaths() as $checked) {
            if (str_starts_with($checked . '/', $relative . '/')) {
                return $checked;
            }
        }

        return null;
    }

    /**
     * One entry of the exclude list, or null when it is no object; an entry with problems still
     * makes one, which of() never hands out.
     */
    private function exclusion(string $at, mixed $entry): Exclusion|null
    {
        if (! is_array($entry) || array_is_list($entry)) {
            $this->problems[] = sprintf('%s must be an object of paths, sniffs and reason.', $at);

            return null;
        }

        foreach (array_keys($entry) as $field) {
            if (in_array($field, self::FIELDS, true)) {
                continue;
            }

            $this->problems[] = sprintf(
                '%s.%s is no setting: an exclusion holds paths, sniffs and reason.',
                $at,
                $field,
            );
        }

        $paths = $this->paths($at, $entry['paths'] ?? null);

        $sniffs = $this->sniffs($at, $entry['sniffs'] ?? null);

        $this->reason($at, $entry['reason'] ?? null);

        return new Exclusion($paths, $sniffs);
    }

    /** @return list<Exclusion> */
    private function exclusions(mixed $settings): array
    {
        if ($settings === null) {
            return [];
        }

        if (! is_array($settings)) {
            $this->problems[] = sprintf('%s must be an object holding "exclude".', self::AT);

            return [];
        }

        if ($settings !== [] && array_is_list($settings)) {
            $this->problems[] = sprintf('%s must be an object holding "exclude".', self::AT);

            return [];
        }

        foreach (array_keys($settings) as $key) {
            if ($key === 'exclude') {
                continue;
            }

            $this->problems[] = sprintf('%s.%s is no setting: the only one is "exclude".', self::AT, $key);
        }

        $entries = $settings['exclude'] ?? [];

        if (! is_array($entries) || ! array_is_list($entries)) {
            $this->problems[] = sprintf('%s.exclude must be a list of exclusions.', self::AT);

            return [];
        }

        $exclusions = [];

        foreach (array_keys($entries) as $index) {
            $exclusion = $this->exclusion(sprintf('%s.exclude[%d]', self::AT, $index), $entries[$index]);

            if (! $exclusion instanceof Exclusion) {
                continue;
            }

            $exclusions[] = $exclusion;
        }

        return $exclusions;
    }

    /** Whether $relative lies strictly inside a path the run checks: below it, never being it. */
    private function inside(string $relative): bool
    {
        return array_any(
            $this->project->relativePaths(),
            static fn (string $checked): bool => str_starts_with($relative, $checked . '/'),
        );
    }

    /**
     * The exclusions of the project's composer.json.
     *
     * @return list<Exclusion>
     *
     * @throws InvalidSettings
     */
    public static function of(Project $project): array
    {
        $settings = new self($project);

        $exclusions = $settings->exclusions($project->settings());

        if ($settings->problems !== []) {
            throw InvalidSettings::of($project->file(), $settings->problems);
        }

        return $exclusions;
    }

    /**
     * Why $path, as $relative under the root, is no path to exclude: matching the whole project,
     * missing, covering a checked path whole, or inside none; null when it is one.
     */
    private function pathProblem(string $at, string $path, string $relative): string|null
    {
        $prefix = $this->prefix($relative);

        if ($prefix === '') {
            return sprintf(
                '%s.paths holds "%s", which matches the whole project: '
                . 'start the pattern inside a path PHP_CodeSniffer checks, such as tests/Fixture/*.',
                $at,
                $path,
            );
        }

        if (! file_exists($this->project->root . '/' . $prefix)) {
            return sprintf('%s.paths holds "%s", which does not exist.', $at, $path);
        }

        $covered = $this->covered($prefix);

        if ($covered !== null && $prefix !== $relative) {
            return sprintf(
                '%s.paths holds "%s", whose pattern starts at all of %s/: '
                . 'start it inside a directory of %s/, such as %s/Legacy/*.',
                $at,
                $path,
                $covered,
                $covered,
                $covered,
            );
        }

        if ($covered !== null) {
            return sprintf(
                '%s.paths holds "%s", which covers all of %s/: '
                . 'name the files or directories inside it that need the exclusion.',
                $at,
                $path,
                $covered,
            );
        }

        if (! $this->inside($prefix)) {
            return sprintf(
                '%s.paths holds "%s", which lies in no path PHP_CodeSniffer checks (%s): name one inside them.',
                $at,
                $path,
                implode(', ', $this->project->relativePaths()),
            );
        }

        return null;
    }

    /**
     * The paths of one exclusion, relative to the root, after checking each names something inside
     * a path the run checks, strictly, that exists.
     *
     * @return list<string>
     */
    private function paths(string $at, mixed $value): array
    {
        $paths = [];

        foreach ($this->strings($at, 'paths', $value) as $path) {
            $relative = Project::relative($path);

            if ($relative === null || $relative === '') {
                $this->problems[] = sprintf(
                    '%s.paths holds "%s", which is no path inside the project: '
                    . 'name one relative to the root, without "..".',
                    $at,
                    $path,
                );

                continue;
            }

            $problem = $this->pathProblem($at, $path, $relative);

            if ($problem !== null) {
                $this->problems[] = $problem;

                continue;
            }

            $paths[] = $relative;
        }

        return $paths;
    }

    /** The segments of $relative before the first one holding a wildcard; "" when the first does. */
    private function prefix(string $relative): string
    {
        $segments = [];

        foreach (explode('/', $relative) as $segment) {
            if (strpbrk($segment, '*?[') !== false) {
                break;
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    private function reason(string $at, mixed $reason): void
    {
        if (is_string($reason) && trim($reason) !== '') {
            return;
        }

        $this->problems[] = sprintf(
            '%s.reason must say why PHP_CodeSniffer cannot check the code there: no exclusion goes without one.',
            $at,
        );
    }

    /**
     * The sniff codes of one exclusion; none when the exclusion names no sniff, which excludes the
     * paths from every sniff.
     *
     * @return list<string>
     */
    private function sniffs(string $at, mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        $sniffs = [];

        foreach ($this->strings($at, 'sniffs', $value) as $sniff) {
            if (preg_match(self::SNIFF, $sniff) !== 1) {
                $this->problems[] = sprintf(
                    '%s.sniffs holds "%s", which is no sniff code: name one as Standard.Category.Sniff.',
                    $at,
                    $sniff,
                );

                continue;
            }

            $sniffs[] = $sniff;
        }

        return $sniffs;
    }

    /**
     * The non-empty strings a field lists, or none with a problem when it lists anything else.
     *
     * @return list<string>
     */
    private function strings(string $at, string $field, mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            $this->problems[] = sprintf('%s.%s must list at least one %s.', $at, $field, substr($field, 0, -1));

            return [];
        }

        $strings = [];

        foreach ($value as $item) {
            if (! is_string($item) || trim($item) === '') {
                $this->problems[] = sprintf(
                    '%s.%s must hold %s only.',
                    $at,
                    $field,
                    $field === 'sniffs' ? 'sniff codes' : 'paths',
                );

                return [];
            }

            $strings[] = $item;
        }

        return $strings;
    }
}
