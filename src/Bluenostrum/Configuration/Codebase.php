<?php

declare(strict_types=1);

namespace Bluenostrum\Configuration;

use Bluenostrum\Composer\Project;
use RuntimeException;

use function array_map;
use function array_pop;
use function array_values;
use function explode;
use function file_exists;
use function implode;
use function is_array;
use function is_readable;
use function is_string;
use function rtrim;
use function sprintf;
use function str_repeat;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * The project PHP_CodeSniffer runs on, read through bluenostrum/plugin-composer, and the paths the
 * run checks, read from its composer.json: every PSR-4, PSR-0, classmap and files entry of autoload
 * and autoload-dev, then the conventional directories, each once and only if it exists and lies
 * outside the vendor directory; the same paths bluenostrum/plugin-rector analyses.
 *
 * @internal Not part of the package's API; the phpcs command is.
 */
final readonly class Codebase
{
    /** Checked whenever they exist, besides the autoload entries: entry points and configuration. */
    private const array CONVENTIONAL_DIRECTORIES = [
        'bin',
        'config',
        'public',
    ];

    /** @param list<string> $paths absolute */
    private function __construct(
        public Project $project,
        private array $paths,
    ) {
    }

    /**
     * The project whose composer.json lies at $root and the paths the run checks in it.
     *
     * @throws RuntimeException When composer.json is missing, unreadable or holds no JSON object, or maps the root.
     */
    public static function at(string $root): self
    {
        if (! is_readable($root . '/composer.json')) {
            throw new RuntimeException(sprintf('No readable composer.json in %s to read the paths from.', $root));
        }

        $project = Project::at($root);

        $composer = $project->composer();

        $declared = [];

        foreach (['autoload', 'autoload-dev'] as $section) {
            $declared = [...$declared, ...self::declared(self::map($composer[$section] ?? null))];
        }

        return new self($project, self::existing($root, $declared, self::vendor($root, $composer)));
    }

    /**
     * The PSR-4, PSR-0, classmap and files entries of one autoload section, in that order.
     *
     * @param array<mixed> $autoload
     *
     * @return list<string>
     */
    private static function declared(array $autoload): array
    {
        $declared = [];

        foreach (['psr-4', 'psr-0'] as $standard) {
            $namespaces = self::map($autoload[$standard] ?? null);

            foreach (array_map(self::strings(...), $namespaces) as $directories) {
                foreach ($directories as $directory) {
                    $declared[] = $directory;
                }
            }
        }

        return [
            ...$declared,
            ...self::strings($autoload['classmap'] ?? null),
            ...self::strings($autoload['files'] ?? null),
        ];
    }

    /**
     * The declared entries, then the conventional directories, resolved under $root, each once and
     * only if it exists and lies outside $vendor: a file of a dependency that autoload-dev loads
     * is the dependency's, not the project's to check.
     *
     * @param list<string> $declared
     *
     * @return list<string>
     */
    private static function existing(string $root, array $declared, string $vendor): array
    {
        $paths = [];

        foreach ([...$declared, ...self::CONVENTIONAL_DIRECTORIES] as $entry) {
            $path = self::resolve($root, $entry);

            if (! file_exists($path) || str_starts_with($path . '/', $vendor . '/')) {
                continue;
            }

            $paths[$path] = $path;
        }

        return array_values($paths);
    }

    /** @return array<mixed> the value when it is an array, else none */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * The segments of a relative path with "." and ".." collapsed, "./src", "src/" and "src" alike,
     * or null when they reach the root or a directory above it. A path leaving the root sideways,
     * "../shared", is kept.
     */
    private static function normalised(string $relative): string|null
    {
        $segments = [];

        $climbs = 0;

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment !== '..') {
                $segments[] = $segment;

                continue;
            }

            if ($segments === []) {
                ++$climbs;

                continue;
            }

            array_pop($segments);
        }

        if ($segments === []) {
            return null;
        }

        return str_repeat('../', $climbs) . implode('/', $segments);
    }

    /** @return list<string> the paths the run checks, absolute */
    public function paths(): array
    {
        return $this->paths;
    }

    /**
     * The checked paths relative to the root, in order; one outside the root stays absolute.
     *
     * @return list<string>
     */
    public function relativePaths(): array
    {
        $root = $this->project->root;

        return array_map(
            static fn (string $path): string => str_starts_with($path, $root . '/')
                ? substr($path, strlen($root) + 1)
                : $path,
            $this->paths,
        );
    }

    /**
     * An absolute entry as it is; a relative one under $root. An entry reaching the root or a
     * directory above it, the filesystem root included, is refused: the run would check vendor/
     * along with it.
     */
    private static function resolve(string $root, string $entry): string
    {
        $entry = str_replace('\\', '/', $entry);

        $absolute = str_starts_with($entry, '/');

        $path = $absolute ? rtrim($entry, '/') : self::normalised($entry);

        if ($path === null || $path === '') {
            throw new RuntimeException(sprintf(
                '%s/composer.json maps "%s", the project root or a directory above it, which would make '
                . 'PHP_CodeSniffer check vendor/; map the directories that hold the code.',
                $root,
                $entry,
            ));
        }

        return $absolute ? $path : $root . '/' . $path;
    }

    /**
     * The value when it is a string, its string items when it is an array, else none, so
     * an entry of an unexpected shape is ignored rather than fatal.
     *
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        if (is_string($value)) {
            return [$value];
        }

        $strings = [];

        foreach (self::map($value) as $item) {
            if (! is_string($item)) {
                continue;
            }

            $strings[] = $item;
        }

        return $strings;
    }

    /**
     * Composer's vendor directory under $root: config.vendor-dir, "vendor" by default. Unlike
     * Project::vendor(), an absolute directory or one beside the root is honoured, and one
     * reaching the root is refused, so no checked path inside it slips in.
     *
     * @param array<mixed> $composer
     */
    private static function vendor(string $root, array $composer): string
    {
        $configured = self::strings(self::map($composer['config'] ?? null)['vendor-dir'] ?? null);

        return self::resolve($root, $configured[0] ?? 'vendor');
    }
}
