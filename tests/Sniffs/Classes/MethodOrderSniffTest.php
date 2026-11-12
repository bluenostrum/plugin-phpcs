<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Sniffs\Classes;

use Bluenostrum\Sniffs\Classes\MethodOrderSniff;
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

#[CoversClass(MethodOrderSniff::class)]
final class MethodOrderSniffTest extends TestCase
{
    private const string SNIFF_CODE = 'Bluenostrum.Classes.MethodOrder';

    private const string FIXTURE_DIR = __DIR__ . '/../../Fixture/MethodOrder/';

    /** @return iterable<string, array{string}> */
    public static function fixerProvider(): iterable
    {
        yield 'wrong alphabetical order' => ['WrongAlphabeticalOrder.inc'];
        yield 'factory after public' => ['FactoryAfterPublic.inc'];
        yield 'constructor not first' => ['ConstructorNotFirst.inc'];
        yield 'docblocks and attributes' => ['WithDocblocksAndAttributes.inc'];
        yield 'modifiers and abstract method' => ['WithModifiers.inc'];
        yield 'enum with a nested function' => ['EnumWithNestedFunction.inc'];
    }

    /**
     * Returns error messages for a fixture file.
     *
     * @return list<string>
     */
    private function getErrorsForFixture(string $fixture): array
    {
        $localFile = $this->processFixture($fixture);

        /** @var array<int, array<int, list<array{message: string, source: string}>>> $allErrors */
        $allErrors = $localFile->getErrors();

        $messages = [];

        foreach ($allErrors as $allError) {
            foreach ($allError as $columnErrors) {
                foreach ($columnErrors as $columnError) {
                    if ($columnError['source'] !== self::SNIFF_CODE . '.IncorrectMethodOrder') {
                        continue;
                    }

                    $messages[] = $columnError['message'];
                }
            }
        }

        return $messages;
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

    #[TestDox('Methods are compared case-insensitively')]
    public function testCaseInsensitiveOrder(): void
    {
        $errors = $this->getErrorsForFixture('CaseInsensitiveOrder.inc');

        Assert::assertSame(['Method "Banana()" is out of order. Expected "apple()" at this position.'], $errors);
    }

    #[TestDox('Error when constructor is not the first method')]
    public function testConstructorNotFirstProducesError(): void
    {
        $errors = $this->getErrorsForFixture('ConstructorNotFirst.inc');

        Assert::assertNotSame([], $errors);
    }

    #[TestDox('No errors for correctly ordered methods')]
    public function testCorrectOrderProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('CorrectOrder.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('Error when a method that sorts earlier comes after one that sorts later')]
    public function testFactoryAfterPublicProducesError(): void
    {
        $errors = $this->getErrorsForFixture('FactoryAfterPublic.inc');

        Assert::assertNotSame([], $errors);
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

    #[TestDox('Fixer reorders atomically when another fixer already changed tokens in the method region')]
    public function testFixerWaitsForConflictingLineEndingFix(): void
    {
        $config = new Config([
            '--standard=' . dirname(__DIR__, 3) . '/src/Bluenostrum',
            '--sniffs=' . self::SNIFF_CODE . ',Generic.Files.LineEndings',
        ]);

        $fixture = (string) file_get_contents(self::FIXTURE_DIR . 'WrongAlphabeticalOrder.inc');

        $content = str_replace("\n", "\r\n", $fixture);

        $dummyFile = new DummyFile($content, new Ruleset($config), $config);

        $dummyFile->process();

        $dummyFile->fixer->fixFile();

        Assert::assertSame(
            file_get_contents(self::FIXTURE_DIR . 'WrongAlphabeticalOrder.inc.fixed'),
            $dummyFile->fixer->getContents(),
        );
    }

    #[TestDox('Error for a method directly after the opening brace')]
    public function testMethodAfterOpeningBraceProducesError(): void
    {
        $errors = $this->getErrorsForFixture('MethodAfterOpeningBrace.inc');

        Assert::assertSame(['Method "beta()" is out of order. Expected "alpha()" at this position.'], $errors);
    }

    #[TestDox('A function without a name is left out of the order')]
    public function testNamelessMethodIsLeftOut(): void
    {
        $errors = $this->getErrorsForFixture('NamelessMethod.inc');

        Assert::assertSame(['Method "zeta()" is out of order. Expected "alpha()" at this position.'], $errors);
    }

    #[TestDox('No errors when private sorts before public alphabetically')]
    public function testPrivateBeforePublicAlphabeticallyIsCorrect(): void
    {
        $errors = $this->getErrorsForFixture('PrivateBeforePublic.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('Reporting without fixing leaves the file untouched')]
    public function testReportingLeavesFileUntouched(): void
    {
        $localFile = $this->processFixture('WrongAlphabeticalOrder.inc');

        Assert::assertSame(
            file_get_contents(self::FIXTURE_DIR . 'WrongAlphabeticalOrder.inc'),
            $localFile->fixer->getContents(),
        );
    }

    #[TestDox('No errors for a class with a single method')]
    public function testSingleMethodProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('SingleMethod.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('No errors for a class whose body is never closed')]
    public function testUnfinishedClassProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('UnfinishedClass.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('Error when methods with docblocks and attributes are not alphabetical')]
    public function testWithDocblocksAndAttributesProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WithDocblocksAndAttributes.inc');

        Assert::assertNotSame([], $errors);
    }

    #[TestDox('Error when methods are not in alphabetical order')]
    public function testWrongAlphabeticalOrderProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongAlphabeticalOrder.inc');

        Assert::assertNotSame([], $errors);
    }
}
