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
use function strlen;
use function substr;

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
        yield 'arguments spanning several tokens and nested commas' => ['WrongComplexArguments.inc'];
        yield 'partially multi-line calls' => ['WrongPartialMultiLine.inc'];
        yield 'call on the open tag line' => ['OpenTagLine.inc'];
    }

    /**
     * Returns every error raised for a fixture file as "line:code", in file order.
     *
     * @return list<string>
     */
    private function getErrorLinesForFixture(string $fixture): array
    {
        $localFile = $this->processFixture($fixture);

        /** @var array<int, array<int, list<array{message: string, source: string}>>> $allErrors */
        $allErrors = $localFile->getErrors();

        $lines = [];

        foreach ($allErrors as $line => $allError) {
            foreach ($allError as $columnErrors) {
                foreach ($columnErrors as $columnError) {
                    $lines[] = $line . ':' . substr($columnError['source'], strlen(self::SNIFF_CODE) + 1);
                }
            }
        }

        return $lines;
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

    private function processFixture(
        string $fixture,
        string $sniffs = self::SNIFF_CODE,
        string $tabWidth = '4',
    ): LocalFile {
        $standardPath = dirname(__DIR__, 3) . '/src/Bluenostrum';

        $config = new Config([
            '--standard=' . $standardPath . ',Generic',
            '--sniffs=' . $sniffs,
            '--tab-width=' . $tabWidth,
        ]);

        $ruleset = new Ruleset($config);

        $path = self::FIXTURE_DIR . $fixture;

        $localFile = new LocalFile($path, $ruleset, $config);

        $localFile->process();

        return $localFile;
    }

    #[TestDox('Calls through the alias of an aliased import are checked, calls under the original short name are not')]
    public function testAliasedImportChecksOnlyTheAlias(): void
    {
        Assert::assertSame(['13:NotMultiLine'], $this->getErrorLinesForFixture('AliasedImport.inc'));
    }

    #[TestDox('Both errors when a call is single line and lacks a blank line')]
    public function testBothViolationsProduceBothErrors(): void
    {
        $errors = $this->getErrorsForFixture('WrongBoth.inc');

        Assert::assertContains(self::SNIFF_CODE . '.NotMultiLine', $errors);

        Assert::assertContains(self::SNIFF_CODE . '.NoBlankLineAfter', $errors);
    }

    #[TestDox('A conflicting fix by another sniff rolls the whole call rewrite back to the next loop')]
    public function testConflictingFixIsAppliedAtomically(): void
    {
        $localFile = $this->processFixture(
            'TabConflict.inc',
            self::SNIFF_CODE . ',Generic.WhiteSpace.DisallowTabIndent',
        );

        $localFile->fixer->fixFile();

        Assert::assertSame(
            file_get_contents(self::FIXTURE_DIR . 'TabConflict.inc.fixed'),
            $localFile->fixer->getContents(),
        );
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

        $result = $localFile->fixer->getContents();

        $expectedPath = self::FIXTURE_DIR . $fixture . '.fixed';

        $expected = file_get_contents($expectedPath);

        Assert::assertSame($expected, $result);
    }

    #[TestDox('Errors for a fully qualified Webmozart Assert call, not for an unimported short name')]
    public function testFullyQualifiedProducesError(): void
    {
        Assert::assertSame(
            [
                '11:NotMultiLine',
                '11:NoBlankLineAfter',
            ],
            $this->getErrorLinesForFixture('FullyQualified.inc'),
        );
    }

    #[TestDox('An import with a leading backslash is recognised')]
    public function testLeadingBackslashImportIsRecognised(): void
    {
        Assert::assertSame(['13:NotMultiLine'], $this->getErrorLinesForFixture('LeadingBackslashImport.inc'));
    }

    #[TestDox('Error when a call is not followed by a blank line')]
    public function testMissingBlankLineProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongMissingBlankLine.inc');

        Assert::assertContains(self::SNIFF_CODE . '.NoBlankLineAfter', $errors);
    }

    #[TestDox('An import statement naming several classes is recognised by its first name')]
    public function testMultipleImportsAreRecognised(): void
    {
        Assert::assertSame(['14:NotMultiLine'], $this->getErrorLinesForFixture('MultipleImports.inc'));
    }

    #[TestDox('A call without arguments needs no multi-line form, only the blank line after it')]
    public function testNoArgumentsNeedsOnlyTheBlankLine(): void
    {
        Assert::assertSame(['13:NoBlankLineAfter'], $this->getErrorLinesForFixture('NoArguments.inc'));
    }

    #[TestDox('No errors for an Assert class that is not Webmozart')]
    public function testNonWebmozartAssertProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('NotWebmozartAssert.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('Every partially multi-line call is reported')]
    public function testPartialMultiLineCallsProduceErrors(): void
    {
        Assert::assertSame(
            [
                '13:NotMultiLine',
                '17:NotMultiLine',
                '21:NotMultiLine',
                '25:NotMultiLine',
            ],
            $this->getErrorLinesForFixture('WrongPartialMultiLine.inc'),
        );
    }

    #[TestDox('Reporting without fixing leaves the file content untouched')]
    public function testReportingDoesNotChangeContent(): void
    {
        $localFile = $this->processFixture('WrongBoth.inc');

        Assert::assertSame(0, $localFile->fixer->getFixCount());

        Assert::assertSame(file_get_contents(self::FIXTURE_DIR . 'WrongBoth.inc'), $localFile->fixer->getContents());
    }

    #[TestDox('Error when a call is written on a single line')]
    public function testSingleLineProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongSingleLine.inc');

        Assert::assertContains(self::SNIFF_CODE . '.NotMultiLine', $errors);
    }

    #[TestDox('A call with whitespace before the double colon is checked')]
    public function testSpacedDoubleColonIsChecked(): void
    {
        Assert::assertSame(['13:NotMultiLine'], $this->getErrorLinesForFixture('SpacedDoubleColon.inc'));
    }

    #[TestDox('Only Assert calls that start a statement and call a named method are checked')]
    public function testStatementPositions(): void
    {
        Assert::assertSame(
            [
                '13:NotMultiLine',
                '17:NotMultiLine',
                '21:NotMultiLine',
            ],
            $this->getErrorLinesForFixture('StatementPositions.inc'),
        );
    }

    #[TestDox("Without tab expansion the arguments keep the call's own tab indentation plus one indent step")]
    public function testTabIndentationIsKept(): void
    {
        $localFile = $this->processFixture('TabIndented.inc', tabWidth: '0');

        $localFile->fixer->fixFile();

        Assert::assertSame(
            file_get_contents(self::FIXTURE_DIR . 'TabIndented.inc.fixed'),
            $localFile->fixer->getContents(),
        );
    }

    #[TestDox('A call cut off before its argument list is ignored')]
    public function testUnfinishedCallIsIgnored(): void
    {
        Assert::assertSame([], $this->getErrorLinesForFixture('UnfinishedCall.inc'));
    }

    #[TestDox('A call without a terminating semicolon needs no blank line after it')]
    public function testUnterminatedCallNeedsNoBlankLine(): void
    {
        Assert::assertSame(['4:NotMultiLine'], $this->getErrorLinesForFixture('UnterminatedCall.inc'));
    }

    #[TestDox('An import without a terminating semicolon is ignored')]
    public function testUnterminatedImportIsIgnored(): void
    {
        Assert::assertSame([], $this->getErrorLinesForFixture('UnterminatedImport.inc'));
    }
}
