<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Configuration;

use Bluenostrum\Composer\InvalidSettings;
use Bluenostrum\Configuration\Codebase;
use Bluenostrum\Configuration\Configuration;
use Bluenostrum\Standard;
use Bluenostrum\Tests\TemporaryProject;
use PHP_CodeSniffer\Config;
use PHP_CodeSniffer\Files\FileList;
use PHP_CodeSniffer\Ruleset;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function dirname;
use function file_get_contents;
use function file_put_contents;
use function json_encode;
use function mkdir;
use function restore_error_handler;
use function rmdir;
use function set_error_handler;
use function sort;
use function sprintf;
use function strlen;
use function substr;
use function unlink;

use const E_WARNING;
use const JSON_THROW_ON_ERROR;

#[CoversClass(Configuration::class)]
#[CoversClass(Standard::class)]
final class ConfigurationTest extends TestCase
{
    /** The standard this repository ships, as the written file refers to it from elsewhere. */
    private function ruleset(): string
    {
        return Standard::RULESET;
    }

    #[TestDox('The configuration applies the standard by path to every checked path, with the exclusions')]
    public function testGeneratesTheConfiguration(): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/']],
            'autoload-dev' => ['psr-4' => ['Acme\\Tests\\' => 'tests/']],
            'extra' => [
                'bluenostrum' => [
                    'exclude' => [
                        ['paths' => ['test-project', 'generated/*.php'], 'reason' => 'No code to check.'],
                    ],
                    'phpcs' => [
                        'exclude' => [
                            ['paths' => ['tests/Fixture', 'src/Legacy/*'], 'reason' => 'Fixtures and generated code.'],
                            [
                                'sniffs' => ['Bluenostrum.Enums.EnumValueSnakeCase', 'Generic.Files.LineLength'],
                                'paths' => ['src/Http.php'],
                                'reason' => 'External names.',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $files = [
            'src/Http.php',
            'src/Legacy/Old.php',
            'tests/Fixture/A.php',
            'bin/console',
            'test-project/composer.json',
            'generated/A.php',
            'generated/B.php',
        ];

        foreach ($files as $file) {
            $project->write($file);
        }

        Assert::assertSame(
            sprintf(
                "<?xml version=\"1.0\"?>\n<ruleset name=\"project\">\n  <arg value=\"p\"/>\n"
                . "  <arg name=\"report\" value=\"full\"/>\n  <rule ref=\"%1\$s\"/>\n"
                . "  <file>../src</file>\n  <file>../tests</file>\n  <file>../bin</file>\n"
                . "  <exclude-pattern>tests/Fixture</exclude-pattern>\n"
                . "  <exclude-pattern>src/Legacy/*</exclude-pattern>\n"
                . "  <rule ref=\"Bluenostrum.Enums.EnumValueSnakeCase\">\n"
                . "    <exclude-pattern>src/Http.php</exclude-pattern>\n  </rule>\n"
                . "  <rule ref=\"Generic.Files.LineLength\">\n    <exclude-pattern>src/Http.php</exclude-pattern>\n"
                . "  </rule>\n"
                . "  <exclude-pattern>(?-i)^%2\$s/test-project(?=/|\$)</exclude-pattern>\n"
                . "  <exclude-pattern>(?-i)^%2\$s/generated/A\\x2ephp(?=/|\$)</exclude-pattern>\n"
                . "  <exclude-pattern>(?-i)^%2\$s/generated/B\\x2ephp(?=/|\$)</exclude-pattern>\n</ruleset>\n",
                $this->ruleset(),
                $project->root,
            ),
            Configuration::for(Codebase::at($project->root)),
        );
    }

    #[TestDox('PHP_CodeSniffer leaves out each path of a shared exclusion and what lies under it, nothing else')]
    public function testLeavesOutTheSharedExclusionsOnly(): void
    {
        $directory = new TemporaryProject();

        $root = 'a(b*';

        $files = [
            'src/A.php',
            'src/Generated.php',
            'src/GeneratedTest.php',
            'src/tests/Fixture/A.php',
            'tests/ATest.php',
            'tests/Fixture/A.php',
            'tests/Fixture/Deep/B.php',
            'tests/FixtureTest.php',
            'tests/Fixtures/C.php',
            'tests/fixture/D.php',
        ];

        foreach ($files as $file) {
            $directory->write($root . '/' . $file);
        }

        $exclude = [['paths' => ['tests/Fixture', 'src/Generated.php'], 'reason' => 'No code to check.']];

        $directory->write($root . '/composer.json', json_encode([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/']],
            'autoload-dev' => ['psr-4' => ['Acme\\Tests\\' => 'tests/']],
            'extra' => ['bluenostrum' => ['exclude' => $exclude]],
        ], JSON_THROW_ON_ERROR));

        $codebase = Codebase::at($directory->root . '/' . $root);

        $config = new Config(['--standard=' . Configuration::write($codebase)]);

        $checked = [];

        foreach (new FileList($config, new Ruleset($config)) as $file) {
            $checked[] = substr($file->getFilename(), strlen($codebase->project->root) + 1);
        }

        sort($checked);

        Assert::assertSame(
            [
                'src/A.php',
                'src/GeneratedTest.php',
                'src/tests/Fixture/A.php',
                'tests/ATest.php',
                'tests/FixtureTest.php',
                'tests/Fixtures/C.php',
                'tests/fixture/D.php',
            ],
            $checked,
        );
    }

    #[TestDox('The standard is referred to by its absolute path when it lies outside the root, a sibling included')]
    public function testRefersToTheStandardAbsolutelyWhenOutsideTheRoot(): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['psr-4' => ['Acme\\' => 'src/']]]);

        $project->write('src/A.php');

        $sibling = $project->root . '-package';

        mkdir($sibling);

        try {
            file_put_contents($sibling . '/ruleset.xml', '<ruleset/>');

            foreach ([$this->ruleset(), $sibling . '/ruleset.xml'] as $ruleset) {
                Assert::assertStringContainsString(
                    sprintf('<rule ref="%s"/>', $ruleset),
                    Configuration::for(Codebase::at($project->root), $ruleset),
                );
            }
        } finally {
            unlink($sibling . '/ruleset.xml');

            rmdir($sibling);
        }
    }

    #[TestDox('The standard is referred to up from var/, relative to the root, when the package is under it')]
    public function testRefersToTheStandardRelativeToTheRootWhenInstalledUnderIt(): void
    {
        $repository = dirname(__DIR__, 2);

        Assert::assertStringContainsString(
            '<rule ref="../src/Bluenostrum/ruleset.xml"/>',
            Configuration::for(Codebase::at($repository)),
        );
    }

    #[TestDox('write() fails naming the file it cannot write')]
    public function testRefusesAnUnwritableFile(): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['psr-4' => ['Acme\\' => 'src/']]]);

        $project->write('src/A.php');

        mkdir($project->root . '/var/phpcs.xml.dist', recursive: true);

        set_error_handler(static fn (): bool => true, E_WARNING);

        try {
            Configuration::write(Codebase::at($project->root));

            Assert::fail('No exception was thrown.');
        } catch (RuntimeException $runtimeException) {
            Assert::assertSame(
                sprintf('Could not write %s/var/phpcs.xml.dist.', $project->root),
                $runtimeException->getMessage(),
            );
        } finally {
            restore_error_handler();
        }
    }

    #[TestDox('Settings that weaken the standard stop the generation')]
    public function testRefusesWeakenedSettings(): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/']],
            'extra' => ['bluenostrum' => ['phpcs' => ['exclude' => [['paths' => ['src']]]]]],
        ]);

        $project->write('src/A.php');

        $this->expectException(InvalidSettings::class);

        Configuration::for(Codebase::at($project->root));
    }

    #[TestDox('The configuration is written as var/phpcs.xml.dist, var/ created when missing')]
    public function testWritesTheConfigurationUnderVar(): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['psr-4' => ['Acme\\' => 'src/']]]);

        $project->write('src/A.php');

        Assert::assertDirectoryDoesNotExist($project->root . '/var');

        $file = Configuration::write(Codebase::at($project->root));

        Assert::assertSame($project->root . '/var/phpcs.xml.dist', $file);

        Assert::assertSame(Configuration::for(Codebase::at($project->root)), file_get_contents($file));

        $project->write('src/B.php');

        Assert::assertSame($file, Configuration::write(Codebase::at($project->root)));
    }
}
