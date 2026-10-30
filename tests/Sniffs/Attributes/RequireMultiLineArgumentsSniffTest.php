<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Sniffs\Attributes;

use Bluenostrum\Sniffs\Attributes\RequireMultiLineArgumentsSniff;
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
use function str_starts_with;

#[CoversClass(RequireMultiLineArgumentsSniff::class)]
final class RequireMultiLineArgumentsSniffTest extends TestCase
{
    private const string SNIFF_CODE = 'Bluenostrum.Attributes.RequireMultiLineArguments';

    private const string FIXTURE_DIR = __DIR__ . '/../../Fixture/RequireMultiLineArguments/';

    /** @return iterable<string, array{string}> */
    public static function fixerProvider(): iterable
    {
        yield 'single-line attributes' => ['SingleLine.inc'];
        yield 'partially multi-line attributes' => ['PartialMultiLine.inc'];
        yield 'intra-group attribute' => ['IntraGroup.inc'];
    }

    /**
     * Returns the errors raised by this sniff for a fixture file.
     *
     * @return list<array{message: string, source: string, fixable: bool}>
     */
    private function getErrorsForFixture(string $fixture): array
    {
        $localFile = $this->processFixture($fixture);

        /** @var array<int, array<int, list<array{message: string, source: string, fixable: bool}>>> $allErrors */
        $allErrors = $localFile->getErrors();
        $errors    = [];

        foreach ($allErrors as $allError) {
            foreach ($allError as $columnErrors) {
                foreach ($columnErrors as $columnError) {
                    if (! str_starts_with($columnError['source'], self::SNIFF_CODE . '.')) {
                        continue;
                    }

                    $errors[] = $columnError;
                }
            }
        }

        return $errors;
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

    #[TestDox('No errors for correctly formatted attributes')]
    public function testCorrectProducesNoErrors(): void
    {
        Assert::assertSame([], $this->getErrorsForFixture('Correct.inc'));
    }

    #[DataProvider('fixerProvider')]
    #[TestDox('Fixed output passes the sniff without further errors')]
    public function testFixedOutputIsClean(string $fixture): void
    {
        Assert::assertSame([], $this->getErrorsForFixture($fixture . '.fixed'));
    }

    #[DataProvider('fixerProvider')]
    #[TestDox('Fixer produces expected output for $_dataName')]
    public function testFixerProducesExpectedOutput(string $fixture): void
    {
        $localFile = $this->processFixture($fixture);

        $localFile->fixer->fixFile();

        $result   = $localFile->fixer->getContents();
        $expected = file_get_contents(self::FIXTURE_DIR . $fixture . '.fixed');

        Assert::assertSame($expected, $result);
    }

    #[TestDox('Error for an attribute inside a joined group')]
    public function testIntraGroupProducesError(): void
    {
        $errors = $this->getErrorsForFixture('IntraGroup.inc');

        Assert::assertCount(1, $errors);
        Assert::assertSame(self::SNIFF_CODE . '.MultiLineRequired', $errors[0]['source']);
    }

    #[TestDox('Error code OneArgumentPerLine for partially multi-line attributes')]
    public function testPartialMultiLineProducesError(): void
    {
        $errors = $this->getErrorsForFixture('PartialMultiLine.inc');

        Assert::assertCount(4, $errors);

        foreach ($errors as $error) {
            Assert::assertSame(self::SNIFF_CODE . '.OneArgumentPerLine', $error['source']);
        }
    }

    #[TestDox('Error code MultiLineRequired for single-line attributes')]
    public function testSingleLineProducesError(): void
    {
        $errors = $this->getErrorsForFixture('SingleLine.inc');

        Assert::assertCount(8, $errors);

        foreach ($errors as $error) {
            Assert::assertSame(self::SNIFF_CODE . '.MultiLineRequired', $error['source']);
        }

        Assert::assertSame(
            'Attribute ORM\UniqueConstraint has 2 arguments and must be written with one argument per line.',
            $errors[0]['message'],
        );
    }

    #[TestDox('Attribute with a comment between arguments is reported but not fixable')]
    public function testWithCommentIsReportedButNotFixed(): void
    {
        $errors = $this->getErrorsForFixture('WithComment.inc');

        Assert::assertCount(1, $errors);
        Assert::assertFalse($errors[0]['fixable']);

        $localFile = $this->processFixture('WithComment.inc');
        $localFile->fixer->fixFile();

        Assert::assertSame(file_get_contents(self::FIXTURE_DIR . 'WithComment.inc'), $localFile->fixer->getContents());
    }
}
