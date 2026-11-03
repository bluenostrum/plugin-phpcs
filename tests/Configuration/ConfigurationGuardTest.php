<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Configuration;

use Bluenostrum\Configuration\ConfigurationAudit;
use Bluenostrum\Configuration\ConfigurationGuard;
use Bluenostrum\Configuration\ConfigurationReference;
use Bluenostrum\Configuration\CoverageAudit;
use Bluenostrum\Configuration\MessageCode;
use Bluenostrum\Configuration\ProjectPaths;
use Bluenostrum\Sniffs\Configuration\ConfigurationGuardSniff;
use Bluenostrum\Tests\TemporaryProject;
use PHP_CodeSniffer\Config;
use PHP_CodeSniffer\Exceptions\DeepExitException;
use PHP_CodeSniffer\Ruleset;
use PHP_CodeSniffer\Util\ExitCode;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use Symfony\Component\Process\Process;

use function array_combine;
use function array_map;
use function chdir;
use function dirname;
use function file_put_contents;
use function getcwd;
use function implode;
use function sprintf;

use const PHP_BINARY;
use const PHP_EOL;

#[CoversClass(ConfigurationGuardSniff::class)]
#[CoversClass(ConfigurationGuard::class)]
#[CoversClass(ConfigurationAudit::class)]
#[CoversClass(CoverageAudit::class)]
#[CoversClass(ConfigurationReference::class)]
#[CoversClass(MessageCode::class)]
#[CoversClass(ProjectPaths::class)]
final class ConfigurationGuardTest extends TestCase
{
    /** The standard over the project's paths: what passes. */
    private const string STANDARD = '<rule ref="Bluenostrum"/><file>src</file><file>tests</file>';

    /** The config settings a ruleset's <config> sets for the rest of the process. */
    private const array EXIT_SETTINGS = ['ignore_errors_on_exit', 'ignore_warnings_on_exit'];

    /** The advice the guard gives for a code off for all of a path. */
    private const string SCOPE_IT = ': exclude it only for the files that need it.';

    /**
     * The message the guard stops the run with for the weakenings, one per line.
     *
     * @param list<string> $weakenings
     */
    private function failure(array $weakenings): string
    {
        return "ERROR: The PHP_CodeSniffer configuration is weaker than bluenostrum/plugin-phpcs's:" . PHP_EOL
            . ' - ' . implode(PHP_EOL . ' - ', $weakenings) . PHP_EOL . PHP_EOL;
    }

    /**
     * Builds the ruleset of a phpcs.xml.dist in the project's root from that root, as a run does,
     * and returns how the guard stops it, or "" when it lets it through.
     */
    private function guard(string $root, string $rules): string
    {
        file_put_contents($root . '/phpcs.xml.dist', '<?xml version="1.0"?><ruleset>' . $rules . '</ruleset>');
        $previous = getcwd();

        Assert::assertIsString($previous);

        chdir($root);

        try {
            new Ruleset(new Config(['--standard=' . $root . '/phpcs.xml.dist']));

            return '';
        } catch (DeepExitException $deepExitException) {
            Assert::assertSame(ExitCode::PROCESS_ERROR, $deepExitException->getCode());

            return $deepExitException->getMessage();
        } finally {
            chdir($previous);

            $config = new Config(['--standard=Generic']);

            foreach (self::EXIT_SETTINGS as $setting) {
                $config->setConfigData($setting, null, true);
            }
        }
    }

    /**
     * A project with code under src/ and tests/, a fixture directory under tests/, an autoload
     * path holding no PHP file and a bin/ script without an extension.
     */
    private function project(): TemporaryProject
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/', 'Acme\\Lib\\' => 'lib/']],
            'autoload-dev' => ['psr-4' => ['Acme\\Tests\\' => 'tests/']],
        ]);

        $project->write('src/Acme/Thing.php');

        $project->write('src/Acme/Other.php');

        $project->write('lib/notes.txt', 'Nothing to check.');

        $project->write('tests/ThingTest.php');

        $project->write('tests/Fixture/Broken.php');

        $project->write('bin/console', "#!/usr/bin/env php\n<?php\n");

        return $project;
    }

    /** @return iterable<string, array{string}> */
    public static function provideAcceptedConfigurations(): iterable
    {
        yield "the standard over the project's paths" => [self::STANDARD];

        yield 'exclusions of some files of each path, globally, for a sniff and for a message' => [
            self::STANDARD
            . '<exclude-pattern>tests/Fixture/*</exclude-pattern>'
            . '<rule ref="Generic.Files.LineLength"><exclude-pattern>src/Acme/Thing.php</exclude-pattern></rule>'
            . '<rule ref="Generic.Files.LineLength.TooLong"><exclude-pattern>*/Thing.php</exclude-pattern></rule>',
        ];

        yield "a global exclusion of the first file of a path, in the files' order" => [
            self::STANDARD . '<exclude-pattern>src/Acme/Other.php</exclude-pattern>',
        ];

        yield "more sniffs, a higher severity, another type and the run's own settings" => [
            self::STANDARD
            . '<rule ref="Generic.PHP.Syntax"/>'
            . '<rule ref="Generic.Files.LineLength"><severity>7</severity></rule>'
            . '<rule ref="Generic.Files.LineLength.TooLong"><type>error</type></rule>'
            . '<arg value="p"/><arg name="report" value="full"/><arg name="parallel" value="4"/>',
        ];

        yield 'a sniff of its own, configured, of a low severity and off everywhere' => [
            self::STANDARD
            . '<rule ref="Squiz.WhiteSpace.OperatorSpacing"><severity>3</severity>'
            . '<properties><property name="ignoreNewlines" value="true"/></properties></rule>'
            . '<rule ref="Squiz.WhiteSpace.OperatorSpacing.SpacingBefore"><exclude-pattern>*</exclude-pattern></rule>',
        ];

        yield 'the exit settings set to what PHP_CodeSniffer reads as off' => [
            self::STANDARD
            . '<config name="ignore_errors_on_exit" value="0"/><config name="ignore_warnings_on_exit" value=""/>',
        ];

        yield 'a file entry covering several paths' => ['<rule ref="Bluenostrum"/><file>.</file>'];

        yield 'a message included where no file is, under its sniff included everywhere, which prevails' => [
            self::STANDARD
            . '<rule ref="Generic.Files.LineLength"><include-pattern>*</include-pattern></rule>'
            . '<rule ref="Generic.Files.LineLength.TooLong"><include-pattern>*/Legacy/*</include-pattern></rule>',
        ];
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function provideWeakenedConfigurations(): iterable
    {
        yield 'sniffs of the standard excluded, one the standard gives properties' => [
            '<rule ref="Bluenostrum"><exclude name="Bluenostrum.Enums.EnumCaseUppercase"/>'
            . '<exclude name="Generic.Files.LineLength"/></rule>'
            . '<file>src</file><file>tests</file>',
            [
                '2 of the sniffs the Bluenostrum standard runs do not run here, among them'
                . ' Bluenostrum.Enums.EnumCaseUppercase, Generic.Files.LineLength:'
                . ' scope a sniff with <exclude-pattern> rather than excluding it.',
            ],
        ];

        yield 'a property of a sniff changed' => [
            self::STANDARD
            . '<rule ref="Generic.Files.LineLength">'
            . '<properties><property name="lineLimit" value="200"/></properties></rule>',
            [
                '1 of the sniffs the Bluenostrum standard runs have other properties here, among them'
                . ' Generic.Files.LineLength: keep the properties the standard gives them.',
            ],
        ];

        yield 'a code given a lower severity' => [
            self::STANDARD . '<rule ref="Generic.Files.LineLength.TooLong"><severity>0</severity></rule>',
            [
                '1 of the codes of the Bluenostrum standard have a lower severity here, among them'
                . ' Generic.Files.LineLength.TooLong:'
                . ' keep their severity, and exclude a code only for the files that need it.',
            ],
        ];

        yield 'errors and warnings hidden by severity' => [
            self::STANDARD . '<arg name="error-severity" value="6"/><arg value="n"/>',
            [
                'The configuration hides errors of severity below 6,'
                . ' where the Bluenostrum standard shows errors of severity 5 and above:'
                . ' drop <arg name="severity">, <arg name="error-severity"> and <arg value="n">.',
                'The configuration hides every warning, where the Bluenostrum standard shows warnings of severity'
                . ' 5 and above: drop <arg name="severity">, <arg name="warning-severity"> and <arg value="n">.',
            ],
        ];

        yield 'warnings alone hidden' => [
            self::STANDARD . '<arg value="n"/>',
            [
                'The configuration hides every warning, where the Bluenostrum standard shows warnings of severity'
                . ' 5 and above: drop <arg name="severity">, <arg name="warning-severity"> and <arg value="n">.',
            ],
        ];

        yield 'sniffs named to run alone, the guard among them' => [
            self::STANDARD
            . '<arg name="sniffs" value="Bluenostrum.Configuration.ConfigurationGuard,Generic.Files.LineLength,'
            . 'Generic.Files.LineEndings,PSR12.Files.OpenTag"/>',
            [
                '<arg name="sniffs"> runs only Bluenostrum.Configuration.ConfigurationGuard, Generic.Files.LineLength,'
                . ' Generic.Files.LineEndings: drop it.',
            ],
        ];

        yield 'a sniff excluded by name' => [
            self::STANDARD . '<arg name="exclude" value="Generic.Files.LineLength"/>',
            ['<arg name="exclude"> leaves out Generic.Files.LineLength: drop it.'],
        ];

        yield 'the files narrowed by a filter, and to the top directories, which leaves src/ out' => [
            self::STANDARD . '<arg name="filter" value="GitModified"/><arg value="l"/>',
            [
                '<arg name="filter"> narrows the files the run checks: drop it.',
                '<arg value="l"> checks only the files directly in each directory: drop it.',
                'The configuration excludes all of src: exclude only the files or directories that need it.',
            ],
        ];

        yield 'the PHP files left out' => [
            self::STANDARD . '<arg name="extensions" value="inc"/>',
            [
                '<arg name="extensions"> leaves out the php files the Bluenostrum standard checks: keep them.',
                'The configuration excludes all of src: exclude only the files or directories that need it.',
                'The configuration excludes all of tests: exclude only the files or directories that need it.',
            ],
        ];

        yield 'warnings alone kept from failing the run' => [
            self::STANDARD . '<config name="ignore_warnings_on_exit" value="1"/>',
            ['ignore_warnings_on_exit is set, so findings no longer fail the run: unset it.'],
        ];

        yield 'errors and warnings kept from failing the run' => [
            self::STANDARD
            . '<config name="ignore_errors_on_exit" value="1"/><config name="ignore_warnings_on_exit" value="true"/>',
            [
                'ignore_errors_on_exit is set, so findings no longer fail the run: unset it.',
                'ignore_warnings_on_exit is set, so findings no longer fail the run: unset it.',
            ],
        ];

        yield 'a project path not checked' => [
            '<rule ref="Bluenostrum"/><file>src</file>',
            ['The configuration does not check tests: add <file>tests</file>.'],
        ];

        yield 'no project path checked, the one without PHP files aside' => [
            '<rule ref="Bluenostrum"/><file>bin</file>',
            [
                'The configuration does not check src: add <file>src</file>.',
                'The configuration does not check tests: add <file>tests</file>.',
            ],
        ];

        yield 'all of a path excluded' => [
            self::STANDARD . '<exclude-pattern>tests/*</exclude-pattern>',
            ['The configuration excludes all of tests: exclude only the files or directories that need it.'],
        ];

        yield 'all of a path excluded by a pattern relative to the file entry above it' => [
            '<rule ref="Bluenostrum"/><file>.</file><exclude-pattern type="relative">^tests/</exclude-pattern>',
            ['The configuration excludes all of tests: exclude only the files or directories that need it.'],
        ];

        yield 'a sniff off for all of a path, a message of it too, and a message of another' => [
            self::STANDARD
            . '<rule ref="Generic.Files.LineLength"><exclude-pattern>tests/*</exclude-pattern></rule>'
            . '<rule ref="Generic.Files.LineLength.TooLong"><exclude-pattern>tests/*</exclude-pattern></rule>'
            . '<rule ref="Generic.Files.LineEndings.InvalidEOLChar"><exclude-pattern>tests/*</exclude-pattern></rule>',
            [
                'The configuration switches 2 codes off for all of tests, among them'
                . ' Generic.Files.LineLength, Generic.Files.LineEndings.InvalidEOLChar:'
                . ' exclude each only for the files that need it.',
            ],
        ];

        yield 'a message off for every file, after the patterns of a sniff of its own' => [
            self::STANDARD
            . '<rule ref="Squiz.WhiteSpace.OperatorSpacing"><exclude-pattern>*/Legacy/*</exclude-pattern></rule>'
            . '<rule ref="Generic.Files.LineLength.TooLong"><exclude-pattern>*</exclude-pattern></rule>',
            [
                'The configuration switches Generic.Files.LineLength.TooLong off for all of src' . self::SCOPE_IT,
                'The configuration switches Generic.Files.LineLength.TooLong off for all of tests' . self::SCOPE_IT,
            ],
        ];

        yield 'a message included only where no file is' => [
            self::STANDARD
            . '<rule ref="Generic.Files.LineLength.TooLong"><include-pattern>*/Legacy/*</include-pattern></rule>',
            [
                'The configuration switches Generic.Files.LineLength.TooLong off for all of src' . self::SCOPE_IT,
                'The configuration switches Generic.Files.LineLength.TooLong off for all of tests' . self::SCOPE_IT,
            ],
        ];

        yield 'a sniff included only where no file is' => [
            self::STANDARD
            . '<rule ref="Generic.Files.LineLength"><include-pattern>*/Legacy/*</include-pattern></rule>',
            [
                'The configuration switches Generic.Files.LineLength off for all of src' . self::SCOPE_IT,
                'The configuration switches Generic.Files.LineLength off for all of tests' . self::SCOPE_IT,
            ],
        ];

        yield 'a category included where no file is, a sniff of it included for one file too' => [
            self::STANDARD
            . '<rule ref="Generic.Files"><include-pattern>*/Legacy/*</include-pattern></rule>'
            . '<rule ref="Generic.Files.LineLength"><include-pattern>*/Thing.php</include-pattern></rule>',
            [
                'The configuration switches 3 codes off for all of src, among them Generic.Files.ByteOrderMark,'
                . ' Generic.Files.LineEndings, Generic.Files.InlineHTML: exclude each only for the files that need it.',
                'The configuration switches 4 codes off for all of tests, among them Generic.Files.ByteOrderMark,'
                . ' Generic.Files.LineEndings, Generic.Files.LineLength: exclude each only for the files that need it.',
            ],
        ];

        yield 'a sniff included everywhere and excluded from a path' => [
            self::STANDARD
            . '<rule ref="Generic.Files.LineLength"><include-pattern>*</include-pattern>'
            . '<exclude-pattern>*/tests/*</exclude-pattern></rule>',
            ['The configuration switches Generic.Files.LineLength off for all of tests' . self::SCOPE_IT],
        ];

        yield 'several sniffs off for all of a path, one file at a time' => [
            self::STANDARD
            . '<rule ref="Generic.Files.LineLength"><exclude-pattern>*/Thing.php</exclude-pattern></rule>'
            . '<rule ref="Generic.Files.LineLength"><exclude-pattern>*/Other.php</exclude-pattern></rule>'
            . '<rule ref="Bluenostrum.Enums.EnumCaseUppercase"><exclude-pattern>src/*</exclude-pattern></rule>',
            [
                'The configuration switches 2 codes off for all of src, among them'
                . ' Bluenostrum.Enums.EnumCaseUppercase, Generic.Files.LineLength:'
                . ' exclude each only for the files that need it.',
            ],
        ];
    }

    #[DataProvider('provideAcceptedConfigurations')]
    #[TestDox('A configuration no weaker than the standard passes: $_dataName')]
    public function testAcceptsAConfigurationNoWeakerThanTheStandard(string $rules): void
    {
        $project = $this->project();

        Assert::assertSame('', $this->guard($project->root, $rules));
    }

    #[TestDox('register() checks only when PHP_CodeSniffer registers the sniff, not when a ruleset calls it otherwise')]
    public function testChecksOnlyWhenRegistered(): void
    {
        $ruleset = new ReflectionClass(CallingRuleset::class)->newInstanceWithoutConstructor();

        Assert::assertSame([], $ruleset->tokens());
    }

    #[TestDox('A file the project autoloads is judged as a path of its own')]
    public function testJudgesAnAutoloadedFile(): void
    {
        $project = $this->project();

        $project->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/'], 'files' => ['helpers.php']],
            'autoload-dev' => ['psr-4' => ['Acme\\Tests\\' => 'tests/']],
        ]);

        $project->write('helpers.php');

        Assert::assertSame('', $this->guard($project->root, self::STANDARD . '<file>helpers.php</file>'));

        Assert::assertSame(
            $this->failure([
                'The configuration switches Generic.Files.LineLength off for all of helpers.php' . self::SCOPE_IT,
            ]),
            $this->guard(
                $project->root,
                self::STANDARD . '<file>helpers.php</file>'
                . '<rule ref="Generic.Files.LineLength"><exclude-pattern>*/helpers.php</exclude-pattern></rule>',
            ),
        );
    }

    #[TestDox('The files of a path are listed in the order of their paths, whatever order the directory lists them in')]
    public function testListsTheFilesInTheOrderOfTheirPaths(): void
    {
        $project = new TemporaryProject();

        $files = ['a.php', 'b/c.php', 'b/d.php', 'e.php', 'f/g.php', 'h.php', 'i.php', 'j.php'];

        foreach ($files as $file) {
            $project->write($file);
        }

        $paths = array_map(static fn (string $file): string => $project->root . '/' . $file, $files);

        Assert::assertSame(
            array_combine($paths, $paths),
            CoverageAudit::files($project->root, $project->root, ConfigurationReference::standard()),
        );
    }

    #[TestDox('A project path outside the root, beside it under a name it starts with, is named in full')]
    public function testNamesAPathOutsideTheRootInFull(): void
    {
        $workspace = new TemporaryProject();

        $shared = $workspace->root . '/app-shared';

        $workspace->write(
            'app/composer.json',
            sprintf('{"autoload": {"psr-4": {"Acme\\\\": ["src/", "%s"]}}}', $shared),
        );

        $workspace->write('app/src/Thing.php');

        $workspace->write('app-shared/Shared.php');

        $app = $workspace->root . '/app';

        Assert::assertSame(
            $this->failure([sprintf('The configuration does not check %1$s: add <file>%1$s</file>.', $shared)]),
            $this->guard($app, sprintf('<rule ref="Bluenostrum"/><file>%s</file>', $app)),
        );
    }

    #[TestDox('PHP_CodeSniffer stops before checking a file, printing the weakenings, with its process error')]
    public function testPhpCodeSnifferStopsOnAWeakerConfiguration(): void
    {
        $project = $this->project();

        $project->write(
            'phpcs.xml.dist',
            '<?xml version="1.0"?><ruleset>' . self::STANDARD . '<exclude-pattern>tests/*</exclude-pattern></ruleset>',
        );

        $process = new Process([PHP_BINARY, dirname(__DIR__, 2) . '/vendor/bin/phpcs', '--no-cache'], $project->root);

        $process->run();

        $weakening = 'The configuration excludes all of tests: exclude only the files or directories that need it.';

        Assert::assertSame(ExitCode::PROCESS_ERROR, $process->getExitCode());

        Assert::assertSame('', $process->getOutput());

        Assert::assertSame($this->failure([$weakening]), $process->getErrorOutput());
    }

    #[TestDox('The guard stops a run it cannot check, keeping the cause')]
    public function testStopsARunItCannotCheck(): void
    {
        $project = $this->project();

        $project->write('composer.json', '{');

        $project->write('phpcs.xml.dist', '<?xml version="1.0"?><ruleset>' . self::STANDARD . '</ruleset>');

        $previous = getcwd();

        Assert::assertIsString($previous);

        chdir($project->root);

        try {
            new Ruleset(new Config(['--standard=' . $project->root . '/phpcs.xml.dist']));
            Assert::fail('The guard let the run through.');
        } catch (DeepExitException $deepExitException) {
            Assert::assertSame(
                'ERROR: ConfigurationGuard cannot check the configuration: '
                . $project->root . '/composer.json is not valid JSON.' . PHP_EOL . PHP_EOL,
                $deepExitException->getMessage(),
            );

            Assert::assertSame(ExitCode::PROCESS_ERROR, $deepExitException->getCode());

            Assert::assertInstanceOf(RuntimeException::class, $deepExitException->getPrevious());
        } finally {
            chdir($previous);
        }
    }

    /** @param list<string> $weakenings */
    #[DataProvider('provideWeakenedConfigurations')]
    #[TestDox('A weaker configuration stops the run, naming each weakening: $_dataName')]
    public function testStopsAWeakerConfiguration(string $rules, array $weakenings): void
    {
        $project = $this->project();

        Assert::assertSame($this->failure($weakenings), $this->guard($project->root, $rules));
    }
}
