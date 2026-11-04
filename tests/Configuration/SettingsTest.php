<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Configuration;

use Bluenostrum\Composer\InvalidSettings;
use Bluenostrum\Configuration\Codebase;
use Bluenostrum\Configuration\Exclusion;
use Bluenostrum\Configuration\Settings;
use Bluenostrum\Tests\TemporaryProject;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

use function array_replace;
use function implode;
use function json_encode;
use function mkdir;

use const JSON_THROW_ON_ERROR;

#[CoversClass(Settings::class)]
#[CoversClass(Exclusion::class)]
final class SettingsTest extends TestCase
{
    private const string AT = 'extra.bluenostrum.phpcs';

    private const string NO_SNIFF = '", which is no sniff code: name one as Standard.Category.Sniff.';

    private const string NO_REASON = '.reason must say why PHP_CodeSniffer cannot check the code there: '
        . 'no exclusion goes without one.';

    private const string SHARED = 'extra.bluenostrum.exclude';

    private const string NO_SHARED_REASON = '.reason must say why the paths hold no code to check: '
        . 'no exclusion goes without one.';

    private const array VALID = [
        'paths' => ['tests/Fixture'],
        'reason' => 'Fixtures hold input and expected output.',
    ];

    /**
     * The valid exclusion with the fields replaced.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private static function entry(array $fields): array
    {
        return array_replace(self::VALID, $fields);
    }

    /**
     * A project with src/, tests/, bin/ and public/ checked, and fixtures/, generated/, docs/ and x1
     * that are not, whose composer.json holds the shared exclusions and the phpcs settings.
     */
    private function layout(TemporaryProject $directory, mixed $exclude, mixed $settings = null): Codebase
    {
        $directory->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/']],
            'autoload-dev' => ['psr-4' => ['Acme\\Tests\\' => 'tests/']],
            'extra' => ['bluenostrum' => ['exclude' => $exclude, 'phpcs' => $settings]],
        ]);

        $files = [
            'src/A.php',
            'tests/ATest.php',
            'tests/Fixture/C.php',
            'bin/console',
            'bin/.keep',
            'public/index.php',
            'fixtures/a/one.php',
            'fixtures/b/two.php',
            'generated/Model.php',
            'docs/example.php',
            'x1',
        ];

        foreach ($files as $file) {
            $directory->write($file);
        }

        return Codebase::at($directory->root);
    }

    /**
     * A project with src/, tests/, config/ and resources/migrations/ checked, and docs/, resource/
     * and srcx/ directories that are not, their names close to checked ones, whose composer.json
     * holds the settings.
     */
    private function project(TemporaryProject $directory, mixed $settings): Codebase
    {
        $directory->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/', 'Migrations\\' => 'resources/migrations/']],
            'autoload-dev' => ['psr-4' => ['Acme\\Tests\\' => 'tests/']],
            'extra' => ['bluenostrum' => ['phpcs' => $settings]],
        ]);

        $files = [
            'src/A.php',
            'src/Legacy/B.php',
            'tests/ATest.php',
            'tests/Fixture/C.php',
            'config/services.php',
            'resources/migrations/V1.php',
            'docs/example.php',
            'resource/example.php',
            'srcx/D.php',
        ];

        foreach ($files as $file) {
            $directory->write($file);
        }

        return Codebase::at($directory->root);
    }

    /**
     * Shared exclusions, and the paths each excludes from every sniff, relative to the root.
     *
     * @return iterable<string, array{mixed, list<list<string>>}>
     */
    public static function provideSharedExclusions(): iterable
    {
        yield 'none' => [null, []];

        yield 'an empty list' => [[], []];

        yield 'a plain path, normalised' => [[self::shared(['./fixtures/'])], [['fixtures']]];

        yield 'a file' => [[self::shared(['generated/Model.php'])], [['generated/Model.php']]];

        yield 'a pattern, expanded and sorted' => [[self::shared(['fixtures/*'])], [['fixtures/a', 'fixtures/b']]];

        yield 'a pattern matching within one segment' => [
            [self::shared(['fixtures/*/one.php', 'fixture*'])],
            [['fixtures/a/one.php', 'fixtures']],
        ];

        yield 'a path outside the checked ones' => [[self::shared(['docs'])], [['docs']]];

        yield 'a pattern leaving a directory of tests/ out' => [[self::shared(['tests/*.php'])], [['tests/ATest.php']]];

        yield 'a pattern leaving a dotfile of bin/ out' => [[self::shared(['bin/*'])], [['bin/console']]];

        yield 'every entry' => [
            [self::shared(['fixtures']), self::shared(['generated/*', 'docs'])],
            [['fixtures', 'generated/Model.php', 'docs']],
        ];
    }

    /**
     * Settings, and the exclusions they make, each as its paths relative to the root and its sniffs.
     *
     * @return iterable<string, array{mixed, list<array{list<string>, list<string>}>}>
     */
    public static function provideValidSettings(): iterable
    {
        yield 'none' => [null, []];

        yield 'empty' => [[], []];

        yield 'no exclusions' => [['exclude' => []], []];

        yield 'every shape' => [
            [
                'exclude' => [
                    self::VALID,
                    ['paths' => ['./src/Legacy/', 'tests/Fixture/*', 'src/Legacy/*/B.php'], 'reason' => 'R.'],
                    [
                        'sniffs' => ['Bluenostrum.Enums.EnumValueSnakeCase', 'Generic.Files.LineLength'],
                        'paths' => ['src/A.php'],
                        'reason' => 'R.',
                    ],
                    ['paths' => ['resources/migrations/V1.php'], 'reason' => 'R.'],
                ],
            ],
            [
                [['tests/Fixture'], []],
                [['src/Legacy', 'tests/Fixture/*', 'src/Legacy/*/B.php'], []],
                [['src/A.php'], ['Bluenostrum.Enums.EnumValueSnakeCase', 'Generic.Files.LineLength']],
                [['resources/migrations/V1.php'], []],
            ],
        ];
    }

    /** @return iterable<string, array{mixed, list<string>}> */
    public static function provideWeakenedSettings(): iterable
    {
        yield 'settings that are no object' => ['exclude', [self::AT . ' must be an object holding "exclude".']];

        yield 'settings that are a list' => [['tests'], [self::AT . ' must be an object holding "exclude".']];

        yield 'an unknown setting' => [
            ['excludes' => []],
            [self::AT . '.excludes is no setting: the only one is "exclude".'],
        ];

        yield 'exclusions that are no list' => [
            ['exclude' => ['first' => self::VALID]],
            [self::AT . '.exclude must be a list of exclusions.'],
        ];

        yield 'exclusions that are a string' => [
            ['exclude' => 'tests'],
            [self::AT . '.exclude must be a list of exclusions.'],
        ];

        yield 'an exclusion that is no object' => [
            ['exclude' => ['tests/Fixture']],
            [self::AT . '.exclude[0] must be an object of paths, sniffs and reason.'],
        ];

        yield 'an exclusion that is an empty list' => [
            ['exclude' => [[]]],
            [self::AT . '.exclude[0] must be an object of paths, sniffs and reason.'],
        ];

        yield 'an unknown field' => [
            ['exclude' => [self::entry(['path' => 'tests'])]],
            [self::AT . '.exclude[0].path is no setting: an exclusion holds paths, sniffs and reason.'],
        ];

        foreach (['missing' => null, 'blank' => " \t", 'a number' => 1] as $name => $reason) {
            yield 'a reason ' . $name => [
                ['exclude' => [self::entry(['reason' => $reason])]],
                [self::AT . '.exclude[0]' . self::NO_REASON],
            ];
        }

        $malformed = [
            'missing' => null,
            'empty' => [],
            'a string' => 'tests/Fixture',
            'a map' => ['a' => 'tests/Fixture'],
        ];

        foreach ($malformed as $name => $paths) {
            yield 'paths ' . $name => [
                ['exclude' => [self::entry(['paths' => $paths])]],
                [self::AT . '.exclude[0].paths must list at least one path.'],
            ];
        }

        $malformed = ['an empty path' => ['tests/Fixture', ''], 'a blank path' => ['  '], 'a number' => [1]];

        foreach ($malformed as $name => $paths) {
            yield 'paths with ' . $name => [
                ['exclude' => [self::entry(['paths' => $paths])]],
                [self::AT . '.exclude[0].paths must hold paths only.'],
            ];
        }

        foreach (['empty' => [], 'a string' => 'Generic.Files.LineLength'] as $name => $sniffs) {
            yield 'sniffs ' . $name => [
                ['exclude' => [self::entry(['sniffs' => $sniffs])]],
                [self::AT . '.exclude[0].sniffs must list at least one sniff.'],
            ];
        }

        yield 'sniffs with a number' => [
            ['exclude' => [self::entry(['sniffs' => [1]])]],
            [self::AT . '.exclude[0].sniffs must hold sniff codes only.'],
        ];

        yield 'codes that are no sniff' => [
            [
                'exclude' => [
                    self::entry(['sniffs' => ['Generic.Files', 'Bluenostrum', 'Generic.Files.LineLength.TooLong']]),
                ],
            ],
            [
                self::AT . '.exclude[0].sniffs holds "Generic.Files' . self::NO_SNIFF,
                self::AT . '.exclude[0].sniffs holds "Bluenostrum' . self::NO_SNIFF,
                self::AT . '.exclude[0].sniffs holds "Generic.Files.LineLength.TooLong' . self::NO_SNIFF,
            ],
        ];

        foreach (['../shared', '/tmp/src', '.', 'src/..', './'] as $path) {
            yield 'the path ' . $path => [
                ['exclude' => [self::entry(['paths' => [$path]])]],
                [
                    self::AT . '.exclude[0].paths holds "' . $path . '", which is no path inside the project: name'
                    . ' one relative to the root, without "..".',
                ],
            ];
        }

        foreach (['*Probe.php', '*/Fixture'] as $path) {
            yield 'the pattern ' . $path => [
                ['exclude' => [self::entry(['paths' => [$path]])]],
                [
                    self::AT . '.exclude[0].paths holds "' . $path . '", which matches the whole project: start the'
                    . ' pattern inside a path PHP_CodeSniffer checks, such as tests/Fixture/*.',
                ],
            ];
        }

        foreach (['src/Missing', 'src/Missing/*', 'tests/Fixture/Gone.php'] as $path) {
            yield 'the missing path ' . $path => [
                ['exclude' => [self::entry(['paths' => [$path]])]],
                [self::AT . '.exclude[0].paths holds "' . $path . '", which does not exist.'],
            ];
        }

        foreach (['src' => 'src', './tests/' => 'tests', 'resources' => 'resources/migrations'] as $path => $covered) {
            yield 'a path covering ' . $path => [
                ['exclude' => [self::entry(['paths' => [$path]])]],
                [
                    self::AT . '.exclude[0].paths holds "' . $path . '", which covers all of ' . $covered . '/: name'
                    . ' the files or directories inside it that need the exclusion.',
                ],
            ];
        }

        $patterns = [
            'src/*' => 'src',
            'config/*.php' => 'config',
            'src/*/B.php' => 'src',
            'resources/*/V1.php' => 'resources/migrations',
        ];

        foreach ($patterns as $path => $covered) {
            yield 'a pattern starting at ' . $path => [
                ['exclude' => [self::entry(['paths' => [$path]])]],
                [
                    self::AT . '.exclude[0].paths holds "' . $path . '", whose pattern starts at all of ' . $covered
                    . '/: start it inside a directory of ' . $covered . '/, such as ' . $covered . '/Legacy/*.',
                ],
            ];
        }

        foreach (['docs/example.php', 'resource', 'resource/example.php', 'srcx', 'srcx/D.php'] as $path) {
            yield 'the path outside the checked ones ' . $path => [
                ['exclude' => [self::entry(['paths' => [$path]])]],
                [
                    self::AT . '.exclude[0].paths holds "' . $path . '", which lies in no path PHP_CodeSniffer'
                    . ' checks (src, resources/migrations, tests, config): name one inside them.',
                ],
            ];
        }

        yield 'every path of one exclusion is checked, whatever the problem of the one before' => [
            ['exclude' => [self::entry(['paths' => ['/tmp/src', 'src', 'docs/example.php']])]],
            [
                self::AT . '.exclude[0].paths holds "/tmp/src", which is no path inside the project: name one'
                . ' relative to the root, without "..".',
                self::AT . '.exclude[0].paths holds "src", which covers all of src/: name the files or directories'
                . ' inside it that need the exclusion.',
                self::AT . '.exclude[0].paths holds "docs/example.php", which lies in no path PHP_CodeSniffer'
                . ' checks (src, resources/migrations, tests, config): name one inside them.',
            ],
        ];

        yield 'every problem of every exclusion at once' => [
            [
                'exclude' => [
                    self::VALID,
                    ['paths' => ['src', 'src/Legacy'], 'reason' => ''],
                    'tests',
                    ['sniffs' => ['Generic'], 'paths' => ['tests/Fixture'], 'reason' => 'R.'],
                ],
                'strict' => false,
            ],
            [
                self::AT . '.strict is no setting: the only one is "exclude".',
                self::AT . '.exclude[1].paths holds "src", which covers all of src/: name the files or directories'
                . ' inside it that need the exclusion.',
                self::AT . '.exclude[1]' . self::NO_REASON,
                self::AT . '.exclude[2] must be an object of paths, sniffs and reason.',
                self::AT . '.exclude[3].sniffs holds "Generic' . self::NO_SNIFF,
            ],
        ];
    }

    /**
     * Shared exclusions, the problems they make, and the settings of extra.bluenostrum.phpcs beside.
     *
     * @return iterable<string, array{0: mixed, 1: list<string>, 2?: mixed}>
     */
    public static function provideWeakenedSharedExclusions(): iterable
    {
        foreach (['a string' => 'fixtures', 'a map' => ['first' => self::shared(['fixtures'])]] as $name => $exclude) {
            yield 'exclusions that are ' . $name => [
                $exclude,
                [self::SHARED . ' must be a list of exclusions, each an object of paths and reason.'],
            ];
        }

        foreach (['a string' => 'fixtures', 'an empty list' => [], 'a list' => ['fixtures']] as $name => $entry) {
            yield 'an exclusion that is ' . $name => [
                [$entry],
                [self::SHARED . '[0] must be an object of paths and reason.'],
            ];
        }

        yield 'an unknown field' => [
            [[...self::shared(['fixtures']), 'sniffs' => ['Generic.Files.LineLength']]],
            [self::SHARED . '[0].sniffs is no setting: an exclusion holds paths and reason.'],
        ];

        $malformed = ['missing' => null, 'empty' => [], 'a string' => 'fixtures', 'a map' => ['a' => 'x']];

        foreach ($malformed as $name => $paths) {
            yield 'paths ' . $name => [
                [['paths' => $paths, 'reason' => 'R.']],
                [self::SHARED . '[0].paths must list at least one path.'],
            ];
        }

        foreach (['an empty path' => ['fixtures', ''], 'a number' => [1]] as $name => $paths) {
            yield 'paths with ' . $name => [
                [self::shared($paths)],
                [self::SHARED . '[0].paths must hold paths only.'],
            ];
        }

        foreach (['missing' => null, 'empty' => '', 'blank' => " \t", 'a number' => 1] as $name => $reason) {
            yield 'a reason ' . $name => [
                [['paths' => ['fixtures'], 'reason' => $reason]],
                [self::SHARED . '[0]' . self::NO_SHARED_REASON],
            ];
        }

        foreach (['/fixtures', '../fixtures', 'fixtures/../..', 'fixtures/..'] as $path) {
            yield 'the path ' . $path => [
                [self::shared([$path])],
                [
                    self::SHARED . '[0].paths holds "' . $path . '", which is no path inside the project: name one'
                    . ' relative to the root, without "..".',
                ],
            ];
        }

        foreach (['.', './'] as $path) {
            yield 'the root ' . $path => [
                [self::shared([$path])],
                [
                    self::SHARED . '[0].paths holds "' . $path . '", which is the whole project: name the files or'
                    . ' directories in it that hold no code to check.',
                ],
            ];
        }

        foreach (['missing', 'fixtures/*.txt', 'fixtures/a/*/one.php', 'x?', '[x]1'] as $path) {
            yield 'the path matching nothing ' . $path => [
                [self::shared([$path])],
                [self::SHARED . '[0].paths holds "' . $path . '", which matches nothing.'],
            ];
        }

        $layout = [
            'src' => ['src'],
            './tests/' => ['tests'],
            'bin' => ['bin'],
            'publi*' => ['public'],
            'src/*' => ['src'],
            'src/*.php' => ['src'],
            'tests/*' => ['tests'],
        ];

        foreach ([...$layout, '*' => ['bin', 'public', 'src', 'tests']] as $path => $directories) {
            $problems = [];

            foreach ($directories as $directory) {
                $problems[] = self::SHARED . '[0].paths holds "' . $path . '", which covers all of ' . $directory
                    . '/: name the files or directories inside it that hold no code to check.';
            }

            yield 'a path covering ' . $path => [[self::shared([$path])], $problems];
        }

        yield 'every problem of every exclusion at once, after those of extra.bluenostrum.phpcs' => [
            [
                'fixtures',
                ['paths' => ['/x', 'missing', 'fixtures'], 'reason' => ''],
                self::shared(['src']),
            ],
            [
                self::AT . '.exclude[0].paths holds "src", which covers all of src/: name the files or directories'
                . ' inside it that need the exclusion.',
                self::SHARED . '[0] must be an object of paths and reason.',
                self::SHARED . '[1].paths holds "/x", which is no path inside the project: name one relative to'
                . ' the root, without "..".',
                self::SHARED . '[1].paths holds "missing", which matches nothing.',
                self::SHARED . '[1]' . self::NO_SHARED_REASON,
                self::SHARED . '[2].paths holds "src", which covers all of src/: name the files or directories'
                . ' inside it that hold no code to check.',
            ],
            ['exclude' => [self::entry(['paths' => ['src']])]],
        ];
    }

    /**
     * A shared exclusion of the paths, with a reason.
     *
     * @param list<mixed> $paths
     *
     * @return array<string, mixed>
     */
    private static function shared(array $paths): array
    {
        return ['paths' => $paths, 'reason' => 'No code to check.'];
    }

    #[TestDox('An empty layout directory is covered by no shared exclusion')]
    public function testLeavesAnEmptyLayoutDirectoryUncovered(): void
    {
        $directory = new TemporaryProject();

        $directory->composer(['extra' => ['bluenostrum' => ['exclude' => [self::shared(['fixtures'])]]]]);

        $directory->write('fixtures/A.php');

        mkdir($directory->root . '/public');

        Assert::assertEquals(
            [new Exclusion(['fixtures'], [], literal: true)],
            Settings::of(Codebase::at($directory->root)),
        );
    }

    #[TestDox('The root of a shared exclusion is matched literally, its "*", "?" and "[" no wildcards')]
    public function testMatchesTheRootLiterally(): void
    {
        $directory = new TemporaryProject();

        foreach (['a*b?c[d]', 'aZZb?c[d]', 'a*bZc[d]', 'a*b?cd'] as $root) {
            $directory->write($root . '/fixtures/A.php');
        }

        $directory->write(
            'a*b?c[d]/composer.json',
            json_encode(
                ['extra' => ['bluenostrum' => ['exclude' => [self::shared(['fixtures'])]]]],
                JSON_THROW_ON_ERROR,
            ),
        );

        Assert::assertEquals(
            [new Exclusion(['fixtures'], [], literal: true)],
            Settings::of(Codebase::at($directory->root . '/a*b?c[d]')),
        );
    }

    /** @param list<string> $problems */
    #[DataProvider('provideWeakenedSettings')]
    #[TestDox('Settings that weaken the standard are refused with every problem: $_dataName')]
    public function testRefusesWeakenedSettings(mixed $settings, array $problems): void
    {
        $directory = new TemporaryProject();

        $project = $this->project($directory, $settings);

        try {
            Settings::of($project);
        } catch (InvalidSettings $invalidSettings) {
            Assert::assertSame(
                $project->project->file()
                . " weakens the PHP_CodeSniffer configuration:\n- " . implode("\n- ", $problems),
                $invalidSettings->getMessage(),
            );

            return;
        }

        Assert::fail('The settings were taken.');
    }

    /**
     * @param list<string> $problems
     * @param mixed        $settings those of extra.bluenostrum.phpcs
     */
    #[DataProvider('provideWeakenedSharedExclusions')]
    #[TestDox('Shared exclusions that are no paths to leave out are refused with every problem: $_dataName')]
    public function testRefusesWeakenedSharedExclusions(mixed $exclude, array $problems, mixed $settings = null): void
    {
        $directory = new TemporaryProject();

        $project = $this->layout($directory, $exclude, $settings);

        try {
            Settings::of($project);
        } catch (InvalidSettings $invalidSettings) {
            Assert::assertSame(
                $project->project->file()
                . " weakens the PHP_CodeSniffer configuration:\n- " . implode("\n- ", $problems),
                $invalidSettings->getMessage(),
            );

            return;
        }

        Assert::fail('The shared exclusions were taken.');
    }

    /** @param list<array{list<string>, list<string>}> $exclusions */
    #[DataProvider('provideValidSettings')]
    #[TestDox('Scoped exclusions with a reason are taken: $_dataName')]
    public function testTakesScopedExclusions(mixed $settings, array $exclusions): void
    {
        $directory = new TemporaryProject();

        $expected = [];

        foreach ($exclusions as [$paths, $sniffs]) {
            $expected[] = new Exclusion($paths, $sniffs, literal: false);
        }

        Assert::assertEquals($expected, Settings::of($this->project($directory, $settings)));
    }

    /** @param list<list<string>> $exclusions */
    #[DataProvider('provideSharedExclusions')]
    #[TestDox('Shared exclusions are taken, their paths expanded, for every sniff: $_dataName')]
    public function testTakesSharedExclusions(mixed $exclude, array $exclusions): void
    {
        $directory = new TemporaryProject();

        $expected = [];

        foreach ($exclusions as $paths) {
            $expected[] = new Exclusion($paths, [], literal: true);
        }

        Assert::assertEquals($expected, Settings::of($this->layout($directory, $exclude)));
    }

    #[TestDox('Shared exclusions come after those of extra.bluenostrum.phpcs')]
    public function testTakesSharedExclusionsAfterThoseOfPhpcs(): void
    {
        $directory = new TemporaryProject();

        $project = $this->layout(
            $directory,
            [self::shared(['fixtures'])],
            ['exclude' => [self::entry(['paths' => ['src/A.php'], 'sniffs' => ['Generic.Files.LineLength']])]],
        );

        Assert::assertEquals(
            [
                new Exclusion(['src/A.php'], ['Generic.Files.LineLength'], literal: false),
                new Exclusion(['fixtures'], [], literal: true),
            ],
            Settings::of($project),
        );
    }
}
