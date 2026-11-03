<?php

declare(strict_types=1);

namespace Bluenostrum\Composer;

use Bluenostrum\Configuration\Configuration;
use Bluenostrum\Configuration\InvalidSettings;
use Bluenostrum\Configuration\Project;
use Composer\Composer;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\IO\IOInterface;
use Composer\Plugin\Capability\CommandProvider;
use Composer\Plugin\Capable;
use Composer\Plugin\PluginInterface;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use Override;
use RuntimeException;

use function getcwd;
use function sprintf;

/**
 * The Composer plugin: provides the phpcs command to every repository that installs the package,
 * and regenerates the repository's phpcs.xml.dist on every install and update, so an editor finds
 * it before the first run. Settings the command would refuse only warn here: the command names
 * them when it runs.
 */
final class Plugin implements PluginInterface, Capable, EventSubscriberInterface
{
    #[Override]
    public function activate(Composer $composer, IOInterface $io): void
    {
    }

    #[Override]
    public function deactivate(Composer $composer, IOInterface $io): void
    {
    }

    /** Writes the project's phpcs.xml.dist after an install or update. */
    public function generate(Event $event): void
    {
        $root = getcwd();

        if ($root === false) {
            return;
        }

        try {
            Configuration::write(Project::at($root));
        } catch (InvalidSettings | RuntimeException $exception) {
            $event->getIO()->writeError(sprintf(
                '<warning>%s was not generated: %s</warning>',
                Configuration::FILE,
                $exception->getMessage(),
            ));
        }
    }

    /** @return array<class-string, class-string> */
    #[Override]
    public function getCapabilities(): array
    {
        return [CommandProvider::class => Commands::class];
    }

    /** @return array<string, string> */
    #[Override]
    public static function getSubscribedEvents(): array
    {
        return [
            ScriptEvents::POST_INSTALL_CMD => 'generate',
            ScriptEvents::POST_UPDATE_CMD => 'generate',
        ];
    }

    #[Override]
    public function uninstall(Composer $composer, IOInterface $io): void
    {
    }
}
