<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Sniffs\Webmozart;

use Bluenostrum\Sniffs\Webmozart\AssertSniff;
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

#[CoversClass(AssertSniff::class)]
final class AssertSniffTest extends TestCase
{
    private const string SNIFF_CODE = 'Bluenostrum.Webmozart.Assert';

    private const string FIXTURE_DIR = __DIR__ . '/../../Fixture/WebmozartAssert/';

    /** @return iterable<string, array{string}> */
    public static function fixerProvider(): iterable
    {
        yield 'wrong single line' => ['WrongSingleLine.inc'];
        yield 'wrong missing blank line' => ['WrongMissingBlankLine.inc'];
        yield 'wrong both' => ['WrongBoth.inc'];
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

    #[TestDox('Both errors when a call is single line and lacks a blank line')]
    public function testBothViolationsProduceBothErrors(): void
    {
        $errors = $this->getErrorsForFixture('WrongBoth.inc');

        Assert::assertContains(self::SNIFF_CODE . '.NotMultiLine', $errors);
        Assert::assertContains(self::SNIFF_CODE . '.NoBlankLineAfter', $errors);
    }

    #[TestDox('No errors for a correctly formatted call')]
    public function testCorrectCallProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('CorrectCall.inc');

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

    #[TestDox('Error for a fully qualified Webmozart Assert call')]
    public function testFullyQualifiedProducesError(): void
    {
        $errors = $this->getErrorsForFixture('FullyQualified.inc');

        Assert::assertContains(self::SNIFF_CODE . '.NotMultiLine', $errors);
    }

    #[TestDox('Error when a call is not followed by a blank line')]
    public function testMissingBlankLineProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongMissingBlankLine.inc');

        Assert::assertContains(self::SNIFF_CODE . '.NoBlankLineAfter', $errors);
    }

    #[TestDox('No errors for an Assert class that is not Webmozart')]
    public function testNonWebmozartAssertProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('NotWebmozartAssert.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('Error when a call is written on a single line')]
    public function testSingleLineProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongSingleLine.inc');

        Assert::assertContains(self::SNIFF_CODE . '.NotMultiLine', $errors);
    }
}
