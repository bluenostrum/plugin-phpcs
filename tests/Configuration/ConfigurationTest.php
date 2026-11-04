<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Configuration;

use Bluenostrum\Configuration\Configuration;
use Bluenostrum\Configuration\InvalidSettings;
use Bluenostrum\Configuration\Project;
use Bluenostrum\Standard;
use Bluenostrum\Tests\TemporaryProject;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

use function dirname;
use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function rmdir;
use function sprintf;
use function unlink;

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
                . "  <arg name=\"report\" value=\"full\"/>\n  <rule ref=\"%s\"/>\n"
                . "  <file>../src</file>\n  <file>../tests</file>\n  <file>../bin</file>\n"
                . "  <exclude-pattern>tests/Fixture</exclude-pattern>\n"
                . "  <exclude-pattern>src/Legacy/*</exclude-pattern>\n"
                . "  <rule ref=\"Bluenostrum.Enums.EnumValueSnakeCase\">\n"
                . "    <exclude-pattern>src/Http.php</exclude-pattern>\n  </rule>\n"
                . "  <rule ref=\"Generic.Files.LineLength\">\n    <exclude-pattern>src/Http.php</exclude-pattern>\n"
                . "  </rule>\n"
                . "  <exclude-pattern>test-project</exclude-pattern>\n"
                . "  <exclude-pattern>generated/A.php</exclude-pattern>\n"
                . "  <exclude-pattern>generated/B.php</exclude-pattern>\n</ruleset>\n",
                $this->ruleset(),
            ),
            Configuration::for(Project::at($project->root)),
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
                    Configuration::for(Project::at($project->root), $ruleset),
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
            Configuration::for(Project::at($repository)),
        );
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

        Configuration::for(Project::at($project->root));
    }

    #[TestDox('The configuration is written as var/phpcs.xml.dist, var/ created when missing')]
    public function testWritesTheConfigurationUnderVar(): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['psr-4' => ['Acme\\' => 'src/']]]);

        $project->write('src/A.php');

        Assert::assertDirectoryDoesNotExist($project->root . '/var');

        $file = Configuration::write(Project::at($project->root));

        Assert::assertSame($project->root . '/var/phpcs.xml.dist', $file);

        Assert::assertSame(Configuration::for(Project::at($project->root)), file_get_contents($file));

        $project->write('src/B.php');

        Assert::assertSame($file, Configuration::write(Project::at($project->root)));
    }
}
