<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Sniffs\Classes;

use Bluenostrum\Sniffs\Classes\AttributeOrderSniff;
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
use function file_put_contents;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

#[CoversClass(AttributeOrderSniff::class)]
final class AttributeOrderSniffTest extends TestCase
{
    private const string SNIFF_CODE = 'Bluenostrum.Classes.AttributeOrder';

    private const string FIXTURE_DIR = __DIR__ . '/../../Fixture/AttributeOrder/';

    /** @return iterable<string, array{string}> */
    public static function fixerProvider(): iterable
    {
        yield 'wrong multiple groups' => ['WrongMultipleGroups.inc'];
        yield 'wrong intra-group' => ['WrongIntraGroup.inc'];
        yield 'wrong groups with arguments' => ['WrongGroupsWithArguments.inc'];
        yield 'wrong property attributes' => ['WrongPropertyAttributes.inc'];
        yield 'wrong parameter attributes' => ['WrongParameterAttributes.inc'];
        yield 'wrong class attributes' => ['WrongClassAttributes.inc'];
        yield 'wrong qualified groups' => ['WrongQualifiedGroups.inc'];
        yield 'wrong fully-qualified groups' => ['WrongFullyQualifiedGroups.inc'];
        yield 'wrong qualified intra-group' => ['WrongQualifiedIntraGroup.inc'];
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
        $messages  = [];

        foreach ($allErrors as $allError) {
            foreach ($allError as $columnErrors) {
                foreach ($columnErrors as $columnError) {
                    if ($columnError['source'] !== self::SNIFF_CODE . '.IncorrectOrder') {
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
        return $this->processPath(self::FIXTURE_DIR . $fixture);
    }

    private function processPath(string $path): LocalFile
    {
        $standardPath = dirname(__DIR__, 3) . '/Bluenostrum';

        $config = new Config([
            '--standard=' . $standardPath,
            '--sniffs=' . self::SNIFF_CODE,
        ]);

        $ruleset = new Ruleset($config);

        $localFile = new LocalFile($path, $ruleset, $config);
        $localFile->process();

        return $localFile;
    }

    #[TestDox('No errors for correctly ordered class attributes')]
    public function testCorrectClassAttributesProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('CorrectClassAttributes.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('No errors for correctly ordered intra-group attributes')]
    public function testCorrectIntraGroupProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('CorrectIntraGroup.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('No errors for correctly ordered multiple groups')]
    public function testCorrectMultipleGroupsProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('CorrectMultipleGroups.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('No errors for correctly ordered parameter attributes')]
    public function testCorrectParameterAttributesProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('CorrectParameterAttributes.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('No errors for correctly ordered property attributes')]
    public function testCorrectPropertyAttributesProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('CorrectPropertyAttributes.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('No errors for a qualified attribute whose arguments hold several bare class-constant references')]
    public function testCorrectQualifiedWithConstantArgumentsProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('CorrectQualifiedWithConstantArguments.inc');

        Assert::assertSame([], $errors);
    }

    #[DataProvider('fixerProvider')]
    #[TestDox('Fixer converges in one pass for $_dataName')]
    public function testFixerConvergesInOnePass(string $fixture): void
    {
        $localFile = $this->processFixture($fixture);

        $localFile->fixer->fixFile();

        $tempPath = tempnam(sys_get_temp_dir(), 'plugin-phpcs-');
        Assert::assertNotFalse($tempPath);

        try {
            file_put_contents($tempPath, $localFile->fixer->getContents());

            $secondPass = $this->processPath($tempPath);

            Assert::assertSame(0, $secondPass->getErrorCount());
            Assert::assertSame(0, $secondPass->getFixableCount());
        } finally {
            unlink($tempPath);
        }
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

    #[TestDox('No errors for a single attribute')]
    public function testSingleAttributeProducesNoErrors(): void
    {
        $errors = $this->getErrorsForFixture('CorrectSingleAttribute.inc');

        Assert::assertSame([], $errors);
    }

    #[TestDox('Error when class attributes are not alphabetical')]
    public function testWrongClassAttributesProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongClassAttributes.inc');

        Assert::assertNotSame([], $errors);
    }

    #[TestDox('Fully-qualified attribute groups sort by their full name')]
    public function testWrongFullyQualifiedGroupsProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongFullyQualifiedGroups.inc');

        Assert::assertSame(
            [
                'Attribute #[\\Doctrine\\ORM\\Mapping\\Table] is out of order. '
                . 'Expected #[\\Doctrine\\ORM\\Mapping\\Entity] at this position.',
            ],
            $errors,
        );
    }

    #[TestDox('Error when attribute groups with arguments are not alphabetical')]
    public function testWrongGroupsWithArgumentsProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongGroupsWithArguments.inc');

        Assert::assertNotSame([], $errors);
    }

    #[TestDox('Error when intra-group attributes are not alphabetical')]
    public function testWrongIntraGroupProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongIntraGroup.inc');

        Assert::assertNotSame([], $errors);
    }

    #[TestDox('Error when multiple attribute groups are not alphabetical')]
    public function testWrongMultipleGroupsProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongMultipleGroups.inc');

        Assert::assertNotSame([], $errors);
    }

    #[TestDox('Error when parameter attributes are not alphabetical')]
    public function testWrongParameterAttributesProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongParameterAttributes.inc');

        Assert::assertNotSame([], $errors);
    }

    #[TestDox('Error when property attributes are not alphabetical')]
    public function testWrongPropertyAttributesProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongPropertyAttributes.inc');

        Assert::assertNotSame([], $errors);
    }

    #[TestDox('Error when qualified attribute groups are not alphabetical')]
    public function testWrongQualifiedGroupsProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongQualifiedGroups.inc');

        Assert::assertSame(
            ['Attribute #[ORM\\Table] is out of order. Expected #[ORM\\Entity] at this position.'],
            $errors,
        );
    }

    #[TestDox('Error when qualified intra-group attributes are not alphabetical')]
    public function testWrongQualifiedIntraGroupProducesError(): void
    {
        $errors = $this->getErrorsForFixture('WrongQualifiedIntraGroup.inc');

        Assert::assertSame(
            ['Attribute ORM\\JoinColumn is out of order. Expected ORM\\Column at this position.'],
            $errors,
        );
    }
}
