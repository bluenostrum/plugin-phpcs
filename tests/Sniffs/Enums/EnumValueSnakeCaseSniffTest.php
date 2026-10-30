<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Sniffs\Enums;

use Bluenostrum\Sniffs\Enums\EnumValueSnakeCaseSniff;
use PHP_CodeSniffer\Config;
use PHP_CodeSniffer\Files\LocalFile;
use PHP_CodeSniffer\Ruleset;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

use function dirname;

#[CoversClass(EnumValueSnakeCaseSniff::class)]
final class EnumValueSnakeCaseSniffTest extends TestCase
{
    private const string SNIFF_CODE = 'Bluenostrum.Enums.EnumValueSnakeCase';

    private const string FIXTURE_DIR = __DIR__ . '/../../Fixture/EnumValueSnakeCase/';

    /**
     * Returns the source code and message of every error for a fixture file.
     *
     * @return list<array{source: string, message: string}>
     */
    private function getErrorsForFixture(string $fixture): array
    {
        $localFile = $this->processFixture($fixture);

        /** @var array<int, array<int, list<array{message: string, source: string}>>> $allErrors */
        $allErrors = $localFile->getErrors();
        $errors    = [];

        foreach ($allErrors as $allError) {
            foreach ($allError as $columnErrors) {
                foreach ($columnErrors as $columnError) {
                    $errors[] = ['source' => $columnError['source'], 'message' => $columnError['message']];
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

        $path      = self::FIXTURE_DIR . $fixture;
        $localFile = new LocalFile($path, $ruleset, $config);
        $localFile->process();

        return $localFile;
    }

    #[TestDox('A case without a value is skipped')]
    public function testCaseWithoutValueProducesNoErrors(): void
    {
        Assert::assertSame([], $this->getErrorsForFixture('CaseWithoutValue.inc'));
    }

    #[TestDox('No errors for snake_case values, and int-backed and pure enums are ignored')]
    public function testCorrectValuesProduceNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('Correct.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('An enum without a body is skipped')]
    public function testUnfinishedEnumIsSkipped(): void
    {
        Assert::assertSame(
            [
                [
                    'source'  => self::SNIFF_CODE . '.NotSnakeCase',
                    'message' => 'Enum string value "Active" must be snake_case.',
                ],
            ],
            $this->getErrorsForFixture('UnfinishedEnum.inc'),
        );
    }

    #[TestDox('One error per non-snake_case string value')]
    public function testWrongValuesProduceErrors(): void
    {
        $source = self::SNIFF_CODE . '.NotSnakeCase';

        Assert::assertSame(
            [
                ['source' => $source, 'message' => 'Enum string value "Active" must be snake_case.'],
                ['source' => $source, 'message' => 'Enum string value "in-progress" must be snake_case.'],
                ['source' => $source, 'message' => 'Enum string value "trailing_" must be snake_case.'],
                ['source' => $source, 'message' => 'Enum string value "Unspaced" must be snake_case.'],
                ['source' => $source, 'message' => 'Enum string value "First" must be snake_case.'],
            ],
            $this->getErrorsForFixture('WrongValue.inc'),
        );
    }
}
