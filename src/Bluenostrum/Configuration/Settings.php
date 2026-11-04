<?php

declare(strict_types=1);

namespace Bluenostrum\Configuration;

use Bluenostrum\Composer\InvalidSettings;
use Bluenostrum\Composer\Problems;
use Bluenostrum\Composer\Project;
use Bluenostrum\Composer\SharedExclusions;

use function array_any;
use function array_is_list;
use function array_keys;
use function explode;
use function file_exists;
use function implode;
use function is_array;
use function preg_match;
use function sprintf;
use function str_starts_with;
use function strpbrk;

/**
 * The exclusions of extra.bluenostrum.phpcs, refused with every problem at once when one would
 * weaken the standard: an exclusion names a reason and the paths it covers, each strictly inside
 * a path the run checks, and the sniffs it leaves out there, or none for every sniff. Nothing an
 * exclusion can say removes a sniff from a whole checked path.
 *
 * Then the paths of extra.bluenostrum.exclude, which every bluenostrum tool leaves out as no code
 * to check, validated and expanded by bluenostrum/plugin-composer, all excluded from every sniff.
 *
 * @internal Not part of the package's API; the phpcs command is.
 */
final readonly class Settings
{
    public const string KEY = 'phpcs';

    private const string AT = 'extra.bluenostrum.' . self::KEY;

    private const array FIELDS = ['paths', 'sniffs', 'reason'];

    /** How the refusal of the settings reads after the file. */
    private const string FAULT = 'weakens the PHP_CodeSniffer configuration';

    /** A sniff code: Standard.Category.Sniff. */
    private const string SNIFF = '/^[A-Z][A-Za-z0-9]*\.[A-Za-z0-9]+\.[A-Za-z0-9]+$/D';

    private Problems $problems;

    private function __construct(
        private Codebase $codebase,
    ) {
        $this->problems = new Problems();
    }

    /**
     * The checked path $relative covers whole, itself or one below it, relative to the root; null
     * when it covers none.
     */
    private function covered(string $relative): string|null
    {
        foreach ($this->codebase->relativePaths() as $checked) {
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
        $entry = $this->problems->entry($at, $entry, self::FIELDS, 'an exclusion');

        if ($entry === null) {
            return null;
        }

        $paths = [];

        foreach ($this->problems->strings($at, 'paths', $entry['paths'] ?? null, 'path', required: true) as $path) {
            $paths = [...$paths, ...$this->scoped($at, $path)];
        }

        $sniffs = $this->sniffs($at, $entry['sniffs'] ?? null);

        $this->problems->reason(
            $at,
            $entry['reason'] ?? null,
            'PHP_CodeSniffer cannot check the code there',
            'exclusion',
        );

        return new Exclusion($paths, $sniffs, literal: false);
    }

    /** @return list<Exclusion> */
    private function exclusions(mixed $settings): array
    {
        if ($settings === null) {
            return [];
        }

        if (! is_array($settings)) {
            $this->problems->add(sprintf('%s must be an object holding "exclude".', self::AT));

            return [];
        }

        if ($settings !== [] && array_is_list($settings)) {
            $this->problems->add(sprintf('%s must be an object holding "exclude".', self::AT));

            return [];
        }

        foreach (array_keys($settings) as $key) {
            if ($key === 'exclude') {
                continue;
            }

            $this->problems->add(sprintf('%s.%s is no setting: the only one is "exclude".', self::AT, $key));
        }

        $at = self::AT . '.exclude';

        $exclusions = [];

        $entries = $this->problems->list($at, $settings['exclude'] ?? null, 'a list of exclusions');

        foreach (array_keys($entries) as $index) {
            $exclusion = $this->exclusion(sprintf('%s[%d]', $at, $index), $entries[$index]);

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
            $this->codebase->relativePaths(),
            static fn (string $checked): bool => str_starts_with($relative, $checked . '/'),
        );
    }

    /**
     * The exclusions of the project's composer.json: those of extra.bluenostrum.phpcs, then one
     * of every path extra.bluenostrum.exclude matches.
     *
     * @return list<Exclusion>
     *
     * @throws InvalidSettings
     */
    public static function of(Codebase $codebase): array
    {
        $settings = new self($codebase);

        $project = $codebase->project;

        $exclusions = $settings->exclusions($project->settings(self::KEY));

        $shared = SharedExclusions::paths($project, $settings->problems);

        $problems = $settings->problems->all();

        if ($problems !== []) {
            throw InvalidSettings::of($project->file(), self::FAULT, $problems);
        }

        return $shared === [] ? $exclusions : [...$exclusions, new Exclusion($shared, [], literal: true)];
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

        if (! file_exists($this->codebase->project->root . '/' . $prefix)) {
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
                implode(', ', $this->codebase->relativePaths()),
            );
        }

        return null;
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

    /**
     * A path of an extra.bluenostrum.phpcs exclusion relative to the root, when it names something
     * inside a path the run checks, strictly, that exists; none, with its problem, when it does
     * not, the root being no path inside the project.
     *
     * @return list<string>
     */
    private function scoped(string $at, string $path): array
    {
        $relative = Project::relative($path);

        if ($relative === null || $relative === '') {
            $this->problems->outside($at . '.paths', $path);

            return [];
        }

        $problem = $this->pathProblem($at, $path, $relative);

        if ($problem === null) {
            return [$relative];
        }

        $this->problems->add($problem);

        return [];
    }

    /**
     * The sniff codes of one exclusion; none when the exclusion names no sniff, which excludes the
     * paths from every sniff.
     *
     * @return list<string>
     */
    private function sniffs(string $at, mixed $value): array
    {
        $sniffs = [];

        foreach ($this->problems->strings($at, 'sniffs', $value, 'sniff', 'sniff codes') as $sniff) {
            if (preg_match(self::SNIFF, $sniff) !== 1) {
                $this->problems->add(sprintf(
                    '%s.sniffs holds "%s", which is no sniff code: name one as Standard.Category.Sniff.',
                    $at,
                    $sniff,
                ));

                continue;
            }

            $sniffs[] = $sniff;
        }

        return $sniffs;
    }
}
