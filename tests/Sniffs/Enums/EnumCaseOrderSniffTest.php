<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Sniffs\Enums;

use Bluenostrum\Sniffs\Enums\EnumCaseOrderSniff;
use PHP_CodeSniffer\Config;
use PHP_CodeSniffer\Files\DummyFile;
use PHP_CodeSniffer\Files\LocalFile;
use PHP_CodeSniffer\Ruleset;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

use function dirname;
use function file_get_contents;
use function str_replace;

#[CoversClass(EnumCaseOrderSniff::class)]
final class EnumCaseOrderSniffTest extends TestCase
{
    private const string SNIFF_CODE = 'Bluenostrum.Enums.EnumCaseOrder';

    private const string FIXTURE_DIR = __DIR__ . '/../../Fixture/EnumCaseOrder/';

    /** @return iterable<string, array{string}> */
    public static function fixerProvider(): iterable
    {
        yield 'wrong order' => ['WrongOrder.inc'];
        yield 'wrong order with blank lines' => ['WrongOrderSpaced.inc'];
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

        $sources = [];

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
        $standardPath = dirname(__DIR__, 3) . '/src/Bluenostrum';

        $config = new Config([
            '--standard=' . $standardPath,
            '--sniffs=' . self::SNIFF_CODE,
        ]);

        $ruleset = new Ruleset($config);

        $path = self::FIXTURE_DIR . $fixture;

        $localFile = new LocalFile($path, $ruleset, $config);

        $localFile->process();

        return $localFile;
    }

    #[TestDox('Error for a case directly after the opening brace')]
    public function testCaseAfterOpeningBraceProducesError(): void
    {
        $errors = $this->getErrorsForFixture('CaseAfterOpeningBrace.inc');

        Assert::assertSame([self::SNIFF_CODE . '.IncorrectCaseOrder'], $errors);
    }

    #[TestDox('No errors for cases already in alphabetical order')]
    public function testCorrectOrderProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('CorrectOrder.inc');

        Assert::assertSame([], $errors);
    }

    #[DataProvider('fixerProvider')]
    #[TestDox('Fixer produces expected output for $_dataName')]
    public function testFixerProducesExpectedOutput(string $fixture): void
    {
        $localFile = $this->processFixture($fixture);

        $localFile->fixer->fixFile();

        $result = $localFile->fixer->getContents();

        $expectedPath = self::FIXTURE_DIR . $fixture . '.fixed';

        $expected = file_get_contents($expectedPath);

        Assert::assertSame($expected, $result);
    }

    #[TestDox('Fixer reorders atomically when another fixer already changed tokens in the case region')]
    public function testFixerWaitsForConflictingLineEndingFix(): void
    {
        $config = new Config([
            '--standard=' . dirname(__DIR__, 3) . '/src/Bluenostrum',
            '--sniffs=' . self::SNIFF_CODE . ',Generic.Files.LineEndings',
        ]);

        $content = str_replace("\n", "\r\n", (string) file_get_contents(self::FIXTURE_DIR . 'WrongOrderSpaced.inc'));

        $dummyFile = new DummyFile($content, new Ruleset($config), $config);

        $dummyFile->process();

        $dummyFile->fixer->fixFile();

        Assert::assertSame(
            file_get_contents(self::FIXTURE_DIR . 'WrongOrderSpaced.inc.fixed'),
            $dummyFile->fixer->getContents(),
        );
    }

    #[TestDox('A case without a name is left out of the order, the cases after it still checked')]
    public function testNamelessCaseIsLeftOut(): void
    {
        $errors = $this->getErrorsForFixture('NamelessCase.inc');

        Assert::assertSame([self::SNIFF_CODE . '.IncorrectCaseOrder'], $errors);
    }

    #[TestDox('Reporting without fixing leaves the file untouched')]
    public function testReportingLeavesFileUntouched(): void
    {
        $localFile = $this->processFixture('WrongOrder.inc');

        Assert::assertSame(file_get_contents(self::FIXTURE_DIR . 'WrongOrder.inc'), $localFile->fixer->getContents());
    }

    #[TestDox('No errors for an enum with a single case')]
    public function testSingleCaseProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('SingleCase.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('No errors for an enum whose body is never closed')]
    public function testUnfinishedEnumProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('UnfinishedEnum.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('A case without a semicolon ends the cases checked')]
    public function testUnterminatedCaseEndsTheCases(): void
    {
        $errors = $this->getErrorsForFixture('UnterminatedCase.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('Error when cases are out of order')]
    public function testWrongOrderProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongOrder.inc');

        Assert::assertContains(self::SNIFF_CODE . '.IncorrectCaseOrder', $errors);
    }
}
