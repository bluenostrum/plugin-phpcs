<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Configuration;

use Bluenostrum\Configuration\Codebase;
use Bluenostrum\Tests\TemporaryProject;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function sprintf;

#[CoversClass(Codebase::class)]
final class CodebaseTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function provideRootEntries(): iterable
    {
        yield 'the project root' => ['./'];
        yield 'above the project root' => ['src/../..'];
        yield 'the filesystem root' => ['/'];
    }

    #[TestDox('Absolute autoload paths are taken as they are, and stay absolute among the relative ones')]
    public function testAbsolutePathsAreTakenAsTheyAre(): void
    {
        $project = new TemporaryProject();

        $elsewhere = new TemporaryProject();

        $elsewhere->write('shared/A.php');

        $project->composer(['autoload' => ['psr-4' => ['Shared\\' => $elsewhere->root . '/shared/']]]);

        Assert::assertSame([$elsewhere->root . '/shared'], Codebase::at($project->root)->paths());

        Assert::assertSame([$elsewhere->root . '/shared'], Codebase::at($project->root)->relativePaths());
    }

    #[TestDox('Dot segments are collapsed, so an entry is checked once under the path it names')]
    public function testCollapsesDotSegments(): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['psr-4' => ['Acme\\' => ['src/../lib/', './lib//./']]]]);

        $project->write('lib/A.php');

        Assert::assertSame([$project->root . '/lib'], Codebase::at($project->root)->paths());
    }

    #[TestDox('Every autoload and autoload-dev entry and the conventional directories, each once if it exists')]
    public function testDerivesEveryExistingEntryOnce(): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => [
                'psr-4' => ['Acme\\' => 'src/', 'Acme\\Lib\\' => ['./lib', 'src']],
                'psr-0' => ['Legacy_' => 'legacy\\'],
                'classmap' => ['generated/', 'missing/'],
                'files' => ['helpers.php'],
            ],
            'autoload-dev' => [
                'psr-4' => ['Acme\\Tests\\' => 'tests/'],
            ],
        ]);

        $files = [
            'src/A.php',
            'lib/B.php',
            'legacy/C.php',
            'generated/D.php',
            'helpers.php',
            'tests/ETest.php',
            'bin/console',
            'config/services.php',
            'public/index.php',
        ];

        foreach ($files as $file) {
            $project->write($file);
        }

        Assert::assertSame(
            [
                $project->root . '/src',
                $project->root . '/lib',
                $project->root . '/legacy',
                $project->root . '/generated',
                $project->root . '/helpers.php',
                $project->root . '/tests',
                $project->root . '/bin',
                $project->root . '/config',
                $project->root . '/public',
            ],
            Codebase::at($project->root)->paths(),
        );

        Assert::assertSame(
            ['src', 'lib', 'legacy', 'generated', 'helpers.php', 'tests', 'bin', 'config', 'public'],
            Codebase::at($project->root)->relativePaths(),
        );
    }

    #[TestDox('Entries of an unexpected shape are ignored, not fatal')]
    public function testIgnoresEntriesOfAnUnexpectedShape(): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => [
                'psr-4' => ['Acme\\' => ['dir' => 'src/', 'bad' => 42]],
                'classmap' => ['other' => null, 'key' => 'lib/'],
                'files' => 'not-a-list',
            ],
            'autoload-dev' => 'not-a-section',
        ]);

        $project->write('src/A.php');

        $project->write('lib/B.php');

        Assert::assertSame([$project->root . '/src', $project->root . '/lib'], Codebase::at($project->root)->paths());
    }

    #[TestDox('A relative entry leaving the root sideways is kept under the directories it climbs')]
    public function testKeepsAnEntryLeavingTheRootSideways(): void
    {
        $workspace = new TemporaryProject();

        $workspace->write('app/composer.json', '{"autoload": {"psr-4": {"Shared\\\\": "../shared/"}}}');

        $workspace->write('shared/A.php');

        Assert::assertSame([$workspace->root . '/app/../shared'], Codebase::at($workspace->root . '/app')->paths());
    }

    #[TestDox('A path beside the root whose name extends the root name stays absolute')]
    public function testKeepsASiblingNamedLikeTheRootAbsolute(): void
    {
        $workspace = new TemporaryProject();

        $workspace->write('app/src/A.php');

        $workspace->write('app-shared/B.php');

        $workspace->write(
            'app/composer.json',
            sprintf('{"autoload": {"psr-4": {"Acme\\\\": "src/", "Shared\\\\": "%s/app-shared/"}}}', $workspace->root),
        );

        Assert::assertSame(
            ['src', $workspace->root . '/app-shared'],
            Codebase::at($workspace->root . '/app')->relativePaths(),
        );
    }

    #[TestDox('An entry in the vendor directory, the configured one or vendor/, is left out; one named alike is kept')]
    public function testLeavesTheVendorDirectoryOut(): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => [
                'psr-4' => ['Acme\\' => 'src/', 'Acme\\Vendored\\' => 'vendor-patches/'],
                'classmap' => ['vendor'],
            ],
            'autoload-dev' => ['files' => ['vendor/acme/tool/autoload.php', 'libraries/acme/tool/bootstrap.php']],
        ]);

        $project->write('src/A.php');

        $project->write('vendor-patches/B.php');

        $project->write('vendor/acme/tool/autoload.php');

        $project->write('libraries/acme/tool/bootstrap.php');

        Assert::assertSame(
            [
                $project->root . '/src',
                $project->root . '/vendor-patches',
                $project->root . '/libraries/acme/tool/bootstrap.php',
            ],
            Codebase::at($project->root)->paths(),
        );

        $project->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/']],
            'autoload-dev' => ['files' => ['vendor/acme/tool/autoload.php', 'libraries/acme/tool/bootstrap.php']],
            'config' => ['vendor-dir' => 'libraries'],
        ]);

        Assert::assertSame(
            [$project->root . '/src', $project->root . '/vendor/acme/tool/autoload.php'],
            Codebase::at($project->root)->paths(),
        );
    }

    #[TestDox('A project without an existing path has none to check')]
    public function testListsNoPathWhenNoneExists(): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['psr-4' => ['Acme\\' => 'src/']]]);

        Assert::assertSame([], Codebase::at($project->root)->paths());
    }

    #[DataProvider('provideRootEntries')]
    #[TestDox('An entry reaching the project root or above is refused, since vendor/ would come with it: $_dataName')]
    public function testRefusesAnEntryReachingTheRoot(string $entry): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['classmap' => [$entry]]]);

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(sprintf(
            '%s/composer.json maps "%s", the project root or a directory above it, which would make '
            . 'PHP_CodeSniffer check vendor/; map the directories that hold the code.',
            $project->root,
            $entry,
        ));

        Codebase::at($project->root);
    }

    #[TestDox('A project without a readable composer.json is refused')]
    public function testRequiresAComposerJson(): void
    {
        $project = new TemporaryProject();

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(
            sprintf('No readable composer.json in %s to read the paths from.', $project->root),
        );

        Codebase::at($project->root);
    }
}
