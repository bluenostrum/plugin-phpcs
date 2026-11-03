<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Configuration;

use Bluenostrum\Configuration\Exclusion;
use Bluenostrum\Configuration\InvalidSettings;
use Bluenostrum\Configuration\Project;
use Bluenostrum\Configuration\Settings;
use Bluenostrum\Tests\TemporaryProject;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

use function array_replace;
use function implode;

#[CoversClass(Settings::class)]
#[CoversClass(InvalidSettings::class)]
#[CoversClass(Exclusion::class)]
final class SettingsTest extends TestCase
{
    private const string AT = 'extra.bluenostrum.phpcs';

    private const string NO_SNIFF = '", which is no sniff code: name one as Standard.Category.Sniff.';

    private const string NO_REASON = '.reason must say why PHP_CodeSniffer cannot check the code there: '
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
     * A project with src/, tests/, config/ and resources/migrations/ checked, and docs/, resource/
     * and srcx/ directories that are not, their names close to checked ones, whose composer.json
     * holds the settings.
     */
    private function project(TemporaryProject $directory, mixed $settings): Project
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

        return Project::at($directory->root);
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
                $project->file() . " weakens the PHP_CodeSniffer configuration:\n- " . implode("\n- ", $problems),
                $invalidSettings->getMessage(),
            );

            return;
        }

        Assert::fail('The settings were taken.');
    }

    /** @param list<array{list<string>, list<string>}> $exclusions */
    #[DataProvider('provideValidSettings')]
    #[TestDox('Scoped exclusions with a reason are taken: $_dataName')]
    public function testTakesScopedExclusions(mixed $settings, array $exclusions): void
    {
        $directory = new TemporaryProject();

        $expected = [];

        foreach ($exclusions as [$paths, $sniffs]) {
            $expected[] = new Exclusion($paths, $sniffs);
        }

        Assert::assertEquals($expected, Settings::of($this->project($directory, $settings)));
    }
}
