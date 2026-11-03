<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Composer;

use Bluenostrum\Composer\PhpcsCommand;
use Bluenostrum\Tests\TemporaryProject;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

use function dirname;
use function file_get_contents;
use function sprintf;
use function symlink;

use const PHP_BINARY;

/**
 * Each test lays a project out the way a consumer installs the package, borrowing this
 * repository's vendor/bin and autoloader, and runs the command from its root through
 * tests/Composer/run.php, as "composer phpcs" runs it.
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

    /** @param list<string> $arguments */
    private function phpcs(TemporaryProject $project, array $arguments): Process
    {
        $process = new Process(
            [PHP_BINARY, __DIR__ . '/run.php', 'phpcs', '--no-ansi', ...$arguments],
            $project->root,
            ['COMPOSER' => false, 'XDEBUG_MODE' => 'off'],
        );

        $process->run();

        return $process;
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

        $process = $this->phpcs($project, ['--fix']);

        Assert::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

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

        $process = $this->phpcs($project, []);

        Assert::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
    }

    #[TestDox('fails without running PHP_CodeSniffer, writing nothing, when the settings would weaken the standard')]
    public function testRefusesWeakenedSettings(): void
    {
        $project = $this->project(['exclude' => [['paths' => ['src'], 'reason' => 'All of it.']]]);

        $process = $this->phpcs($project, ['--fix']);

        Assert::assertSame(2, $process->getExitCode());

        Assert::assertStringContainsString(
            $project->root . "/composer.json weakens the PHP_CodeSniffer configuration:\n"
            . '- extra.bluenostrum.phpcs.exclude[0].paths holds "src", which covers all of src/: name the files or'
            . " directories inside it that need the exclusion.\n",
            $process->getErrorOutput(),
        );

        Assert::assertFileDoesNotExist($project->root . '/var/phpcs.xml.dist');

        Assert::assertSame(self::UNSPACED, file_get_contents($project->root . '/src/A.php'));
    }

    #[TestDox('reports the files the standard rejects, naming the sniff, and writes var/phpcs.xml.dist')]
    public function testReportsTheViolations(): void
    {
        $project = $this->project();

        $process = $this->phpcs($project, []);

        Assert::assertNotSame(0, $process->getExitCode());

        Assert::assertStringContainsString(
            'Bluenostrum.Formatting.StatementSpacing.BlankLineAfter',
            $process->getOutput(),
        );

        Assert::assertFileExists($project->root . '/var/phpcs.xml.dist');

        Assert::assertSame(self::UNSPACED, file_get_contents($project->root . '/src/A.php'));
    }

    #[TestDox('fails naming the missing executable when PHP_CodeSniffer is not installed')]
    public function testRequiresPhpcsInstalled(): void
    {
        $project = $this->project(installed: false);

        $process = $this->phpcs($project, []);

        Assert::assertSame(1, $process->getExitCode());

        Assert::assertStringContainsString(
            'vendor/bin/phpcs is missing: run composer install.',
            $process->getErrorOutput(),
        );
    }
}
