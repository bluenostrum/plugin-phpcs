<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Sniffs\Enums;

use Bluenostrum\Sniffs\Enums\EnumCaseUppercaseSniff;
use PHP_CodeSniffer\Config;
use PHP_CodeSniffer\Files\LocalFile;
use PHP_CodeSniffer\Ruleset;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

use function dirname;

#[CoversClass(EnumCaseUppercaseSniff::class)]
final class EnumCaseUppercaseSniffTest extends TestCase
{
    private const string SNIFF_CODE = 'Bluenostrum.Enums.EnumCaseUppercase';

    private const string FIXTURE_DIR = __DIR__ . '/../../Fixture/EnumCaseUppercase/';

    /**
     * Returns one field of every error raised for a fixture file, in file order.
     *
     * @param 'message'|'source' $field
     *
     * @return list<string>
     */
    private function collectErrors(string $fixture, string $field): array
    {
        $localFile = $this->processFixture($fixture);

        /** @var array<int, array<int, list<array{message: string, source: string}>>> $allErrors */
        $allErrors = $localFile->getErrors();

        $values = [];

        foreach ($allErrors as $allError) {
            foreach ($allError as $columnErrors) {
                foreach ($columnErrors as $columnError) {
                    $values[] = $columnError[$field];
                }
            }
        }

        return $values;
    }

    /**
     * Returns error source codes for a fixture file.
     *
     * @return list<string>
     */
    private function getErrorsForFixture(string $fixture): array
    {
        return $this->collectErrors($fixture, 'source');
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

    #[TestDox('Every non-uppercase case of a single-line enum is reported, the first and those after a valid case too')]
    public function testCompactEnumReportsEveryWrongCase(): void
    {
        Assert::assertSame(
            [
                'Enum case "low" must be UPPERCASE.',
                'Enum case "medium" must be UPPERCASE.',
                'Enum case "myVALUE" must be UPPERCASE.',
            ],
            $this->collectErrors('Compact.inc', 'message'),
        );
    }

    #[TestDox('No errors for UPPERCASE cases in pure and backed enums')]
    public function testCorrectCasesProduceNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('Correct.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('A case without a name is left alone')]
    public function testNamelessCaseIsLeftAlone(): void
    {
        Assert::assertSame(['Enum case "low" must be UPPERCASE.'], $this->collectErrors('NamelessCase.inc', 'message'));
    }

    #[TestDox('No errors for an enum whose body is never closed')]
    public function testUnfinishedEnumProducesNoErrors(): void
    {
        Assert::assertSame([], $this->getErrorsForFixture('UnfinishedEnum.inc'));
    }

    #[TestDox('One error per non-uppercase case')]
    public function testWrongCasesProduceErrors(): void
    {
        $errors = $this->getErrorsForFixture('WrongCase.inc');

        Assert::assertCount(3, $errors);

        Assert::assertContains(self::SNIFF_CODE . '.NotUppercase', $errors);
    }
}
