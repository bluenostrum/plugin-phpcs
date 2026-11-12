<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Composer;

use Bluenostrum\Composer\PhpcsCommand;
use Bluenostrum\Tests\TemporaryProject;
use Composer\Console\Application;
use Composer\Factory;
use Composer\IO\BufferIO;
use Composer\Util\Platform;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

use function chdir;
use function dirname;
use function file_get_contents;
use function getcwd;
use function mkdir;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function symlink;

use const E_WARNING;
use const PHP_BINARY;

/**
 * Each test lays a project out the way a consumer installs the package, borrowing this
 * repository's vendor/bin and autoloader, and runs the command in this process from its root, as
 * "composer phpcs" runs it, and PHP_CodeSniffer with it in a child process.
 */
#[CoversClass(PhpcsCommand::class)]
final class PhpcsCommandTest extends TestCase
{
    private const string UNSPACED = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Acme;\n\nfinal class A\n{\n"
        . "    public function run(): int\n    {\n        \$a = 1;\n        \$b = 2;\n\n        return \$a + \$b;\n"
        . "    }\n}\n";

    private const string SPACED = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Acme;\n\nfinal class A\n{\n"
        . "    public function run(): int\n    {\n        \$a = 1;\n\n        \$b = 2;\n\n        return \$a + \$b;\n"
        . "    }\n}\n";

    /**
     * Runs the command from the project's root in this process, as Composer would with the plugin
     * installed, under XDEBUG_MODE=coverage as a run under coverage would be, the tool's command
     * lines and output captured, and XDEBUG_MODE restored after it.
     *
     * @param array<string, true> $options
     */
    private function phpcs(TemporaryProject $project, array $options = []): Ran
    {
        $executor = new CapturingExecutor();

        $command = new PhpcsCommand($executor);

        $io = new BufferIO();

        $command->setApplication(new Application());

        $command->setIO($io);

        $command->setComposer(Factory::create($io, $project->root . '/composer.json', true, true));

        $directory = getcwd();

        $mode = Platform::getEnv('XDEBUG_MODE');

        Platform::putEnv('XDEBUG_MODE', 'coverage');

        chdir($project->root);

        try {
            $status = new CommandTester($command)->execute($options);
        } finally {
            chdir($directory === false ? '/' : $directory);

            $mode === false ? Platform::clearEnv('XDEBUG_MODE') : Platform::putEnv('XDEBUG_MODE', $mode);
        }

        return new Ran($status, $executor->commands, $executor->xdebugMode, $executor->output, $io->getOutput());
    }

    /**
     * A project with one class missing the blank line Bluenostrum.Formatting.StatementSpacing
     * requires, PHP_CodeSniffer installed as a consumer has it.
     *
     * @param array<string, mixed> $settings extra.bluenostrum.phpcs
     */
    private function project(array $settings = [], bool $installed = true): TemporaryProject
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/']],
            'extra' => ['bluenostrum' => ['phpcs' => $settings]],
        ]);

        $project->write('src/A.php', self::UNSPACED);

        $repository = dirname(__DIR__, 2);

        $project->write(
            'vendor/autoload.php',
            sprintf("<?php\n\nreturn require '%s/vendor/autoload.php';\n", $repository),
        );

        if ($installed) {
            symlink($repository . '/vendor/bin', $project->root . '/vendor/bin');
        }

        return $project;
    }

    #[TestDox('rewrites the files with --fix')]
    public function testFixRewritesTheFiles(): void
    {
        $project = $this->project();

        $ran = $this->phpcs($project, ['--fix' => true]);

        Assert::assertSame(0, $ran->status, $ran->tool . $ran->messages);

        Assert::assertSame(
            [
                [
                    PHP_BINARY,
                    '-d',
                    'memory_limit=2G',
                    $project->root . '/vendor/bin/phpcbf',
                    '--standard=var/phpcs.xml.dist',
                ],
            ],
            $ran->commands,
        );

        Assert::assertSame('off', $ran->xdebugMode);

        Assert::assertSame(self::SPACED, file_get_contents($project->root . '/src/A.php'));
    }

    #[TestDox('passes a project whose settings exclude the sniff for the file')]
    public function testPassesWhenTheSettingsExcludeTheSniff(): void
    {
        $project = $this->project([
            'exclude' => [
                [
                    'sniffs' => ['Bluenostrum.Formatting.StatementSpacing'],
                    'paths' => ['src/A.php'],
                    'reason' => 'Kept for the test.',
                ],
            ],
        ]);

        $ran = $this->phpcs($project);

        Assert::assertSame(0, $ran->status, $ran->tool . $ran->messages);
    }

    #[TestDox('fails without running PHP_CodeSniffer when var/phpcs.xml.dist cannot be written')]
    public function testRefusesAnUnwritableConfiguration(): void
    {
        $project = $this->project();

        mkdir($project->root . '/var/phpcs.xml.dist', recursive: true);

        set_error_handler(static fn (): bool => true, E_WARNING);

        try {
            $ran = $this->phpcs($project);
        } finally {
            restore_error_handler();
        }

        Assert::assertSame(2, $ran->status);

        Assert::assertSame(sprintf("Could not write %s/var/phpcs.xml.dist.\n", $project->root), $ran->messages);

        Assert::assertSame([], $ran->commands);
    }

    #[TestDox('fails without running PHP_CodeSniffer, writing nothing, when the settings would weaken the standard')]
    public function testRefusesWeakenedSettings(): void
    {
        $project = $this->project(['exclude' => [['paths' => ['src'], 'reason' => 'All of it.']]]);

        $ran = $this->phpcs($project, ['--fix' => true]);

        Assert::assertSame(2, $ran->status);

        Assert::assertSame(
            $project->root . "/composer.json weakens the PHP_CodeSniffer configuration:\n"
            . '- extra.bluenostrum.phpcs.exclude[0].paths holds "src", which covers all of src/: name the files or'
            . " directories inside it that need the exclusion.\n",
            $ran->messages,
        );

        Assert::assertFileDoesNotExist($project->root . '/var/phpcs.xml.dist');

        Assert::assertSame([], $ran->commands);

        Assert::assertSame(self::UNSPACED, file_get_contents($project->root . '/src/A.php'));
    }

    #[TestDox('reports the files the standard rejects, naming the sniff, and writes var/phpcs.xml.dist')]
    public function testReportsTheViolations(): void
    {
        $project = $this->project();

        $ran = $this->phpcs($project);

        Assert::assertNotSame(0, $ran->status);

        Assert::assertStringContainsString(
            'Bluenostrum.Formatting.StatementSpacing.BlankLineAfter',
            $ran->tool,
        );

        Assert::assertSame(
            [
                [
                    PHP_BINARY,
                    '-d',
                    'memory_limit=2G',
                    $project->root . '/vendor/bin/phpcs',
                    '--standard=var/phpcs.xml.dist',
                    '-s',
                    '--colors',
                    '--cache',
                ],
            ],
            $ran->commands,
        );

        Assert::assertSame('off', $ran->xdebugMode);

        Assert::assertFileExists($project->root . '/var/phpcs.xml.dist');

        Assert::assertSame(self::UNSPACED, file_get_contents($project->root . '/src/A.php'));
    }

    #[TestDox('fails naming the missing executable when PHP_CodeSniffer is not installed')]
    public function testRequiresPhpcsInstalled(): void
    {
        $project = $this->project(installed: false);

        $ran = $this->phpcs($project);

        Assert::assertSame(1, $ran->status);

        Assert::assertSame($project->root . "/vendor/bin/phpcs is missing: run composer install.\n", $ran->messages);

        Assert::assertSame([], $ran->commands);

        Assert::assertFileDoesNotExist($project->root . '/var/phpcs.xml.dist');
    }
}
