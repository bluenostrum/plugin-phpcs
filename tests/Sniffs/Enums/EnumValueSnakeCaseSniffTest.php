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

    #[TestDox('No errors for snake_case values, and int-backed and pure enums are ignored')]
    public function testCorrectValuesProduceNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('Correct.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('One error per non-snake_case string value')]
    public function testWrongValuesProduceErrors(): void
    {
        $errors = $this->getErrorsForFixture('WrongValue.inc');

        Assert::assertCount(2, $errors);
        Assert::assertContains(self::SNIFF_CODE . '.NotSnakeCase', $errors);
    }
}
