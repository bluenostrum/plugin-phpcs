<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Sniffs\Enums;

use Bluenostrum\Sniffs\Enums\EnumCaseSpacingSniff;
use PHP_CodeSniffer\Config;
use PHP_CodeSniffer\Files\LocalFile;
use PHP_CodeSniffer\Ruleset;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

use function dirname;
use function file_get_contents;

#[CoversClass(EnumCaseSpacingSniff::class)]
final class EnumCaseSpacingSniffTest extends TestCase
{
    private const string SNIFF_CODE = 'Bluenostrum.Enums.EnumCaseSpacing';

    private const string FIXTURE_DIR = __DIR__ . '/../../Fixture/EnumCaseSpacing/';

    /** @return iterable<string, array{string}> */
    public static function fixerProvider(): iterable
    {
        yield 'missing blank line' => ['MissingBlankLine.inc'];
        yield 'extra blank lines' => ['ExtraBlankLines.inc'];
        yield 'with docblock and attribute' => ['WithMeta.inc'];
    }

    /**
     * Returns error source codes for a fixture file.
     *
     * @return list<string>
     */
    private function getErrorsForFixture(string $fixture): array
    {
        $localFile = $this->processFixture($fixture);

        /** @var array<int, array<int, list<array{message: string, source: string}>>> $allErrors */
        $allErrors = $localFile->getErrors();
        $sources   = [];

        foreach ($allErrors as $allError) {
            foreach ($allError as $columnErrors) {
                foreach ($columnErrors as $columnError) {
                    $sources[] = $columnError['source'];
                }
            }
        }

        return $sources;
    }

    private function processFixture(string $fixture): LocalFile
    {
        $standardPath = dirname(__DIR__, 3) . '/Bluenostrum';

        $config = new Config([
            '--standard=' . $standardPath,
            '--sniffs=' . self::SNIFF_CODE,
        ]);

        $ruleset = new Ruleset($config);

        $path      = self::FIXTURE_DIR . $fixture;
        $localFile = new LocalFile($path, $ruleset, $config);
        $localFile->process();

        return $localFile;
    }

    #[TestDox('No errors for cases already separated by one blank line')]
    public function testCorrectSpacingProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('Correct.inc');

        Assert::assertSame([], $errors);
    }

    #[DataProvider('fixerProvider')]
    #[TestDox('Fixer produces expected output for $_dataName')]
    public function testFixerProducesExpectedOutput(string $fixture): void
    {
        $localFile = $this->processFixture($fixture);

        $localFile->fixer->fixFile();

        $result       = $localFile->fixer->getContents();
        $expectedPath = self::FIXTURE_DIR . $fixture . '.fixed';
        $expected     = file_get_contents($expectedPath);

        Assert::assertSame($expected, $result);
    }

    #[TestDox('No errors for an enum with a single case')]
    public function testSingleCaseProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('SingleCase.inc');

        Assert::assertSame([], $errors);
    }

    #[DataProvider('violationProvider')]
    #[TestDox('Error when spacing is wrong for $_dataName')]
    public function testWrongSpacingProducesError(string $fixture): void
    {
        $errors = $this->getErrorsForFixture($fixture);

        Assert::assertContains(self::SNIFF_CODE . '.IncorrectBlankLine', $errors);
    }

    /** @return iterable<string, array{string}> */
    public static function violationProvider(): iterable
    {
        yield 'missing blank line' => ['MissingBlankLine.inc'];
        yield 'extra blank lines' => ['ExtraBlankLines.inc'];
        yield 'with docblock and attribute' => ['WithMeta.inc'];
    }
}
