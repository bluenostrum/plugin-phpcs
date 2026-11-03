<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Configuration;

use Bluenostrum\Configuration\Configuration;
use Bluenostrum\Configuration\InvalidSettings;
use Bluenostrum\Configuration\Project;
use Bluenostrum\Tests\TemporaryProject;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

use function dirname;
use function file_get_contents;
use function realpath;
use function sprintf;

#[CoversClass(Configuration::class)]
final class ConfigurationTest extends TestCase
{
    /** The standard this repository ships, as the generated file refers to it from elsewhere. */
    private function ruleset(): string
    {
        return (string) realpath(dirname(__DIR__, 2) . '/src/Bluenostrum/ruleset.xml');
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

        foreach (['src/Http.php', 'src/Legacy/Old.php', 'tests/Fixture/A.php', 'bin/console'] as $file) {
            $project->write($file);
        }

        Assert::assertSame(
            sprintf(
                "<?xml version=\"1.0\"?>\n<ruleset name=\"project\">\n  <arg value=\"p\"/>\n"
                . "  <arg name=\"report\" value=\"full\"/>\n  <rule ref=\"%s\"/>\n"
                . "  <file>src</file>\n  <file>tests</file>\n  <file>bin</file>\n"
                . "  <exclude-pattern>tests/Fixture</exclude-pattern>\n"
                . "  <exclude-pattern>src/Legacy/*</exclude-pattern>\n"
                . "  <rule ref=\"Bluenostrum.Enums.EnumValueSnakeCase\">\n"
                . "    <exclude-pattern>src/Http.php</exclude-pattern>\n  </rule>\n"
                . "  <rule ref=\"Generic.Files.LineLength\">\n    <exclude-pattern>src/Http.php</exclude-pattern>\n"
                . "  </rule>\n</ruleset>\n",
                $this->ruleset(),
            ),
            Configuration::for(Project::at($project->root)),
        );
    }

    #[TestDox('The standard is referred to relative to the root when the package is installed under it')]
    public function testRefersToTheStandardRelativeToTheRootWhenInstalledUnderIt(): void
    {
        $repository = dirname(__DIR__, 2);

        Assert::assertStringContainsString(
            '<rule ref="src/Bluenostrum/ruleset.xml"/>',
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

    #[TestDox('The configuration is written as phpcs.xml.dist at the root')]
    public function testWritesTheConfigurationAtTheRoot(): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['psr-4' => ['Acme\\' => 'src/']]]);

        $project->write('src/A.php');

        $file = Configuration::write(Project::at($project->root));

        Assert::assertSame($project->root . '/phpcs.xml.dist', $file);

        Assert::assertSame(Configuration::for(Project::at($project->root)), file_get_contents($file));
    }
}
