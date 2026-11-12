<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Sniffs\Enums;

use Bluenostrum\Sniffs\Enums\EnumCaseSpacingSniff;
use PHP_CodeSniffer\Config;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Files\LocalFile;
use PHP_CodeSniffer\Ruleset;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

use function array_fill;
use function dirname;
use function file_get_contents;
use function str_replace;

use const T_ENUM;
use const T_ENUM_CASE;

#[CoversClass(EnumCaseSpacingSniff::class)]
final class EnumCaseSpacingSniffTest extends TestCase
{
    private const string SNIFF_CODE = 'Bluenostrum.Enums.EnumCaseSpacing';

    private const string FIXTURE_DIR = __DIR__ . '/../../Fixture/EnumCaseSpacing/';

    /** @return iterable<string, array{string}> */
    public static function cleanProvider(): iterable
    {
        yield 'one blank line between cases' => ['Correct.inc'];
        yield 'single case' => ['SingleCase.inc'];
        yield 'last case without a semicolon' => ['UnterminatedCase.inc'];
        yield 'enum whose body is never closed' => ['UnfinishedEnum.inc'];
    }

    /** @return iterable<string, array{string}> */
    public static function fixerProvider(): iterable
    {
        yield 'missing blank line' => ['MissingBlankLine.inc'];
        yield 'extra blank lines' => ['ExtraBlankLines.inc'];
        yield 'with docblock and attribute' => ['WithMeta.inc'];
        yield 'docblock and attribute on the case line' => ['Abutting.inc'];
        yield 'one wrong gap after a correct one' => ['MixedSpacing.inc'];
        yield 'enum on the opening tag line' => ['FirstLine.inc'];
    }

    /**
     * Returns the errors raised for a fixture file, keyed by source code and fixability.
     *
     * @return list<array{source: string, fixable: bool}>
     */
    private function getErrorsForFixture(string $fixture): array
    {
        $localFile = $this->processFixture($fixture);

        /** @var array<int, array<int, list<array{message: string, source: string, fixable: bool}>>> $allErrors */
        $allErrors = $localFile->getErrors();

        $errors = [];

        foreach ($allErrors as $allError) {
            foreach ($allError as $columnErrors) {
                foreach ($columnErrors as $columnError) {
                    $errors[] = [
                        'source'  => $columnError['source'],
                        'fixable' => $columnError['fixable'],
                    ];
                }
            }
        }

        return $errors;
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

    #[TestDox('Errors between cases separated by a comment are reported but not fixed')]
    public function testCommentBetweenCasesIsReportedButNotFixed(): void
    {
        $errors = $this->getErrorsForFixture('WithComment.inc');

        $unfixable = [
            'source'  => self::SNIFF_CODE . '.IncorrectBlankLine',
            'fixable' => false,
        ];

        Assert::assertSame([$unfixable, $unfixable, $unfixable], $errors);

        $localFile = $this->processFixture('WithComment.inc');

        $localFile->fixer->fixFile();

        Assert::assertSame(file_get_contents(self::FIXTURE_DIR . 'WithComment.inc'), $localFile->fixer->getContents());
    }

    #[DataProvider('cleanProvider')]
    #[TestDox('No errors for $_dataName')]
    public function testCorrectSpacingProducesNoErrors(string $fixture): void
    {
        Assert::assertSame([], $this->getErrorsForFixture($fixture));
    }

    #[TestDox('A fix that collides with another change in the same pass is discarded whole')]
    public function testFixCollidingWithAnotherChangeIsDiscarded(): void
    {
        $localFile = $this->processFixture('MissingBlankLine.inc');

        $fixer = $localFile->fixer;

        $firstCase = $localFile->findNext(T_ENUM_CASE, 0);

        Assert::assertIsInt($firstCase);

        $secondCase = $localFile->findNext(T_ENUM_CASE, $firstCase + 1);

        Assert::assertIsInt($secondCase);

        $fixer->enabled = true;

        $fixer->replaceToken($secondCase - 1, 'X');

        new ReflectionProperty(File::class, 'activeListener')->setValue($localFile, EnumCaseSpacingSniff::class);

        $enum = $localFile->findNext(T_ENUM, 0);

        Assert::assertIsInt($enum);

        new EnumCaseSpacingSniff()->process($localFile, $enum);

        $expected = str_replace(
            ["'active';\n    case DONE", "'done';\n"],
            ["'active';\nXcase DONE", "'done';\n\n"],
            (string) file_get_contents(self::FIXTURE_DIR . 'MissingBlankLine.inc'),
        );

        Assert::assertSame($expected, $fixer->getContents());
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

    #[TestDox('Cases of an enum declared in a method neither count nor stop the outer check')]
    public function testNestedEnumCasesAreSkipped(): void
    {
        $errors = $this->getErrorsForFixture('NestedEnum.inc');

        Assert::assertSame(
            [
                [
                    'source'  => self::SNIFF_CODE . '.IncorrectBlankLine',
                    'fixable' => false,
                ],
            ],
            $errors,
        );
    }

    #[TestDox('Checking a file without fixing it leaves its content untouched')]
    public function testReportingLeavesContentUntouched(): void
    {
        $localFile = $this->processFixture('MissingBlankLine.inc');

        Assert::assertSame(
            file_get_contents(self::FIXTURE_DIR . 'MissingBlankLine.inc'),
            $localFile->fixer->getContents(),
        );
    }

    #[DataProvider('violationProvider')]
    #[TestDox('Every wrong gap is reported as fixable for $_dataName')]
    public function testWrongSpacingProducesError(string $fixture, int $count): void
    {
        $fixable = [
            'source'  => self::SNIFF_CODE . '.IncorrectBlankLine',
            'fixable' => true,
        ];

        Assert::assertSame(array_fill(0, $count, $fixable), $this->getErrorsForFixture($fixture));
    }

    /** @return iterable<string, array{string, int}> */
    public static function violationProvider(): iterable
    {
        yield 'missing blank line' => ['MissingBlankLine.inc', 2];
        yield 'extra blank lines' => ['ExtraBlankLines.inc', 2];
        yield 'with docblock and attribute' => ['WithMeta.inc', 2];
        yield 'docblock and attribute on the case line' => ['Abutting.inc', 3];
        yield 'one wrong gap after a correct one' => ['MixedSpacing.inc', 1];
        yield 'enum on the opening tag line' => ['FirstLine.inc', 1];
    }
}
