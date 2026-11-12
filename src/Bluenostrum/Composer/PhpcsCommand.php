<?php

declare(strict_types=1);

namespace Bluenostrum\Composer;

use Bluenostrum\Configuration\Codebase;
use Bluenostrum\Configuration\Configuration;
use Composer\Command\BaseCommand;
use Composer\Util\Platform;
use Composer\Util\ProcessExecutor;
use Override;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function getcwd;
use function is_file;
use function is_string;
use function sprintf;

use const PHP_BINARY;

/**
 * composer phpcs: PHP_CodeSniffer on the Bluenostrum standard over the project, on the
 * var/phpcs.xml.dist written from the project's composer.json first, or with --fix phpcbf fixing
 * what it can. The command line is the package's: the project adds nothing to it, so nothing
 * narrows the run; what a project excludes goes under extra.bluenostrum.phpcs in its composer.json.
 */
#[AsCommand(
    name: 'phpcs',
    description: 'Runs PHP_CodeSniffer on the shared bluenostrum standard; phpcbf with --fix',
)]
final class PhpcsCommand extends BaseCommand
{
    /** @param ProcessExecutor|null $executor What runs the tool; Composer's own, writing to the IO, when null. */
    public function __construct(private readonly ProcessExecutor|null $executor = null)
    {
        parent::__construct();
    }

    /** The executable under Composer's bin directory. */
    private function binary(mixed $binDir, string $name): string
    {
        return (is_string($binDir) ? $binDir : 'vendor/bin') . '/' . $name;
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('fix', null, InputOption::VALUE_NONE, 'Fix what phpcbf can instead of reporting');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $fix = $input->getOption('fix') === true;

        $tool = $this->binary($this->requireComposer()->getConfig()->get('bin-dir'), $fix ? 'phpcbf' : 'phpcs');

        if (! is_file($tool)) {
            $this->getIO()->writeError(sprintf('<error>%s is missing: run composer install.</error>', $tool));

            return Command::FAILURE;
        }

        try {
            Configuration::write(Codebase::at((string) getcwd()));
        } catch (RuntimeException $runtimeException) {
            $this->getIO()->writeError($runtimeException->getMessage());

            return Command::INVALID;
        }

        Platform::putEnv('XDEBUG_MODE', 'off');

        $command = [PHP_BINARY, '-d', 'memory_limit=2G', $tool, '--standard=' . Configuration::FILE];

        if (! $fix) {
            $command = [...$command, '-s', '--colors', '--cache'];
        }

        return ($this->executor ?? new ProcessExecutor($this->getIO()))->executeTty($command);
    }
}
