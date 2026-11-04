<?php

declare(strict_types=1);

namespace Bluenostrum\Configuration;

use Closure;

use function array_all;
use function array_any;
use function array_diff;
use function array_filter;
use function array_is_list;
use function array_keys;
use function array_map;
use function explode;
use function file_exists;
use function glob;
use function implode;
use function in_array;
use function is_array;
use function is_dir;
use function is_string;
use function preg_match;
use function scandir;
use function sprintf;
use function str_starts_with;
use function strlen;
use function strpbrk;
use function strtr;
use function substr;
use function trim;

/**
 * The exclusions of extra.bluenostrum.phpcs, refused with every problem at once when one would
 * weaken the standard: an exclusion names a reason and the paths it covers, each strictly inside
 * a path the run checks, and the sniffs it leaves out there, or none for every sniff. Nothing an
 * exclusion can say removes a sniff from a whole checked path.
 *
 * Then the paths of extra.bluenostrum.exclude, which every bluenostrum tool leaves out as no code
 * to check, each excluded from every sniff: an entry names a reason and the paths, a "*" matching
 * within one segment, each expanding to files or directories that exist, never the root nor all of
 * a layout directory: the directory itself, or every entry directly inside it.
 *
 * @internal Not part of the package's API; the phpcs command is.
 */
final class Settings
{
    public const string KEY = 'phpcs';

    /** The key under extra.bluenostrum every bluenostrum tool reads the paths it leaves out from. */
    public const string SHARED_KEY = 'exclude';

    private const string AT = 'extra.bluenostrum.' . self::KEY;

    private const string SHARED_AT = 'extra.bluenostrum.' . self::SHARED_KEY;

    private const array FIELDS = ['paths', 'sniffs', 'reason'];

    private const array SHARED_FIELDS = ['paths', 'reason'];

    /** The directories of the bluenostrum layout, never excluded whole under extra.bluenostrum.exclude. */
    private const array LAYOUT = ['bin', 'public', 'src', 'tests'];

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
     * Whether $matches, relative to the root, cover the layout directory $directory: hold it, or
     * every file and directory directly inside it, dotfiles included, when it holds any.
     *
     * @param list<string> $matches
     */
    private function covers(array $matches, string $directory): bool
    {
        if (in_array($directory, $matches, true)) {
            return true;
        }

        $absolute = $this->project->root . '/' . $directory;

        $listing = is_dir($absolute) ? scandir($absolute) : false;

        $entries = $listing === false ? [] : array_diff($listing, ['.', '..']);

        return $entries !== [] && array_all(
            $entries,
            static fn (string $entry): bool => in_array($directory . '/' . $entry, $matches, true),
        );
    }

    /**
     * $entry as an object of $fields, which $holds names, with a problem for every other field it
     * holds; null, with a problem, when it is no object.
     *
     * @param list<string> $fields
     *
     * @return array<mixed>|null
     */
    private function entry(string $at, mixed $entry, array $fields, string $holds): array|null
    {
        if (! is_array($entry) || array_is_list($entry)) {
            $this->problems[] = sprintf('%s must be an object of %s.', $at, $holds);

            return null;
        }

        foreach (array_keys($entry) as $field) {
            if (in_array($field, $fields, true)) {
                continue;
            }

            $this->problems[] = sprintf('%s.%s is no setting: an exclusion holds %s.', $at, $field, $holds);
        }

        return $entry;
    }

    /**
     * One entry of the exclude list, or null when it is no object; an entry with problems still
     * makes one, which of() never hands out.
     */
    private function exclusion(string $at, mixed $entry): Exclusion|null
    {
        $entry = $this->entry($at, $entry, self::FIELDS, 'paths, sniffs and reason');

        if ($entry === null) {
            return null;
        }

        $paths = $this->paths($at, $entry['paths'] ?? null, $this->scoped(...));

        $sniffs = $this->sniffs($at, $entry['sniffs'] ?? null);

        $this->reason($at, $entry['reason'] ?? null, 'PHP_CodeSniffer cannot check the code there');

        return new Exclusion($paths, $sniffs, literal: false);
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

        return $this->listed(
            self::AT . '.exclude',
            $settings['exclude'] ?? [],
            'a list of exclusions',
            $this->exclusion(...),
        );
    }

    /**
     * The files and directories $relative, below the root, matches, relative to the root and
     * sorted; none, with a problem, when it matches nothing or covers a layout directory.
     *
     * @return list<string>
     */
    private function expanded(string $at, string $path, string $relative): array
    {
        $root = $this->project->root;

        $found = glob(
            strtr($root, ['*' => '\*', '?' => '\?', '[' => '\['])
            . '/' . strtr($relative, ['?' => '\?', '[' => '\[']),
        );

        $matches = array_map(
            static fn (string $match): string => substr($match, strlen($root) + 1),
            $found === false ? [] : $found,
        );

        if ($matches === []) {
            $this->problems[] = sprintf('%s.paths holds "%s", which matches nothing.', $at, $path);
        }

        $layout = array_filter(
            self::LAYOUT,
            fn (string $directory): bool => $this->covers($matches, $directory),
        );

        foreach ($layout as $directory) {
            $this->problems[] = sprintf(
                '%s.paths holds "%s", which covers all of %s/: '
                . 'name the files or directories inside it that hold no code to check.',
                $at,
                $path,
                $directory,
            );
        }

        return $layout === [] ? $matches : [];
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
     * The exclusions $entries list at $at, each made by $exclusion from its location and value;
     * none, with a problem saying they must be $list, when they are no list.
     *
     * @param Closure(string, mixed): (Exclusion|null) $exclusion
     *
     * @return list<Exclusion>
     */
    private function listed(string $at, mixed $entries, string $list, Closure $exclusion): array
    {
        if (! is_array($entries) || ! array_is_list($entries)) {
            $this->problems[] = sprintf('%s must be %s.', $at, $list);

            return [];
        }

        $exclusions = [];

        foreach (array_keys($entries) as $index) {
            $made = $exclusion(sprintf('%s[%d]', $at, $index), $entries[$index]);

            if (! $made instanceof Exclusion) {
                continue;
            }

            $exclusions[] = $made;
        }

        return $exclusions;
    }

    /**
     * The files and directories $relative, a path or a pattern of the shared exclude list, matches
     * under the root, relative to it and sorted; none, with a problem, when it is the root, matches
     * nothing or covers a layout directory. A "*" matches within one segment; "?" and "[" are taken
     * literally, and the root's "*", "?" and "[" too.
     *
     * @return list<string>
     */
    private function matched(string $at, string $path, string $relative): array
    {
        if ($relative !== '') {
            return $this->expanded($at, $path, $relative);
        }

        $this->problems[] = sprintf(
            '%s.paths holds "%s", which is the whole project: '
            . 'name the files or directories in it that hold no code to check.',
            $at,
            $path,
        );

        return [];
    }

    /**
     * The exclusions of the project's composer.json: those of extra.bluenostrum.phpcs, then those
     * of extra.bluenostrum.exclude.
     *
     * @return list<Exclusion>
     *
     * @throws InvalidSettings
     */
    public static function of(Project $project): array
    {
        $settings = new self($project);

        $exclusions = [
            ...$settings->exclusions($project->settings()),
            ...$settings->listed(
                self::SHARED_AT,
                $project->excluded() ?? [],
                'a list of exclusions, each an object of paths and reason',
                $settings->shared(...),
            ),
        ];

        if ($settings->problems !== []) {
            throw InvalidSettings::of($project->file(), $settings->problems);
        }

        return $exclusions;
    }

    /**
     * Records that $path is no path inside the project, absolute or climbing out of it.
     *
     * @return list<string> none
     */
    private function outside(string $at, string $path): array
    {
        $this->problems[] = sprintf(
            '%s.paths holds "%s", which is no path inside the project: '
            . 'name one relative to the root, without "..".',
            $at,
            $path,
        );

        return [];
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
     * The paths of one exclusion, relative to the root, "" for the root itself, after checking
     * each lies inside the project; $resolve turns each into the paths to exclude, or none with
     * its problem.
     *
     * @param Closure(string, string, string): list<string> $resolve
     *
     * @return list<string>
     */
    private function paths(string $at, mixed $value, Closure $resolve): array
    {
        $paths = [];

        foreach ($this->strings($at, 'paths', $value) as $path) {
            $relative = Project::relative($path);

            $paths = [
                ...$paths,
                ...($relative === null ? $this->outside($at, $path) : $resolve($at, $path, $relative)),
            ];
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

    private function reason(string $at, mixed $reason, string $why): void
    {
        if (is_string($reason) && trim($reason) !== '') {
            return;
        }

        $this->problems[] = sprintf('%s.reason must say why %s: no exclusion goes without one.', $at, $why);
    }

    /**
     * A path of an extra.bluenostrum.phpcs exclusion as it is, when it names something inside a
     * path the run checks, strictly, that exists; none, with its problem, when it does not, the
     * root being no path inside the project.
     *
     * @return list<string>
     */
    private function scoped(string $at, string $path, string $relative): array
    {
        if ($relative === '') {
            return $this->outside($at, $path);
        }

        $problem = $this->pathProblem($at, $path, $relative);

        if ($problem === null) {
            return [$relative];
        }

        $this->problems[] = $problem;

        return [];
    }

    /**
     * One entry of extra.bluenostrum.exclude, its paths expanded, for every sniff; null when it is
     * no object.
     */
    private function shared(string $at, mixed $entry): Exclusion|null
    {
        $entry = $this->entry($at, $entry, self::SHARED_FIELDS, 'paths and reason');

        if ($entry === null) {
            return null;
        }

        $paths = $this->paths($at, $entry['paths'] ?? null, $this->matched(...));

        $this->reason($at, $entry['reason'] ?? null, 'the paths hold no code to check');

        return new Exclusion($paths, [], literal: true);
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
