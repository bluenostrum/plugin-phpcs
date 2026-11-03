<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Composer;

use Bluenostrum\Composer\Commands;
use Bluenostrum\Composer\PhpcsCommand;
use Bluenostrum\Composer\Plugin;
use Bluenostrum\Tests\TemporaryProject;
use Composer\Composer;
use Composer\IO\BufferIO;
use Composer\IO\NullIO;
use Composer\Plugin\Capability\CommandProvider;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

use function array_map;
use function chdir;
use function get_debug_type;
use function getcwd;

#[CoversClass(Plugin::class)]
#[CoversClass(Commands::class)]
final class PluginTest extends TestCase
{
    /** @param callable(): void $test */
    private function inProject(TemporaryProject $project, callable $test): void
    {
        $workingDirectory = getcwd();

        Assert::assertIsString($workingDirectory);

        chdir($project->root);

        try {
            $test();
        } finally {
            chdir($workingDirectory);
        }
    }

    #[TestDox('The plugin generates phpcs.xml.dist after an install, and warns, not fails, on weakened settings')]
    public function testGeneratesTheConfigurationOnInstall(): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['psr-4' => ['Acme\\' => 'src/']]]);

        $project->write('src/A.php');

        $plugin = new Plugin();

        $io = new BufferIO();

        $this->inProject($project, static function () use ($plugin, $io): void {
            $plugin->generate(new Event(ScriptEvents::POST_INSTALL_CMD, new Composer(), $io));
        });

        Assert::assertFileExists($project->root . '/phpcs.xml.dist');

        Assert::assertSame('', $io->getOutput());

        $project->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/']],
            'extra' => ['bluenostrum' => ['phpcs' => ['exclude' => [['paths' => ['src']]]]]],
        ]);

        $project->remove('phpcs.xml.dist');

        $this->inProject($project, static function () use ($plugin, $io): void {
            $plugin->generate(new Event(ScriptEvents::POST_UPDATE_CMD, new Composer(), $io));
        });

        Assert::assertFileDoesNotExist($project->root . '/phpcs.xml.dist');

        Assert::assertStringContainsString(
            'phpcs.xml.dist was not generated: ' . $project->root . '/composer.json weakens the PHP_CodeSniffer'
            . " configuration:\n- extra.bluenostrum.phpcs.exclude[0].paths holds \"src\", which covers all of src/",
            $io->getOutput(),
        );
    }

    #[TestDox('The plugin provides the phpcs command, subscribes to the install events, and nothing on activation')]
    public function testProvidesThePhpcsCommand(): void
    {
        $plugin = new Plugin();

        $composer = new Composer();

        $plugin->activate($composer, new NullIO());

        $plugin->deactivate($composer, new NullIO());

        $plugin->uninstall($composer, new NullIO());

        Assert::assertSame([CommandProvider::class => Commands::class], $plugin->getCapabilities());

        Assert::assertSame(
            [ScriptEvents::POST_INSTALL_CMD => 'generate', ScriptEvents::POST_UPDATE_CMD => 'generate'],
            Plugin::getSubscribedEvents(),
        );

        Assert::assertSame([PhpcsCommand::class], array_map(get_debug_type(...), new Commands()->getCommands()));

        Assert::assertSame('phpcs', new PhpcsCommand()->getName());
    }
}
