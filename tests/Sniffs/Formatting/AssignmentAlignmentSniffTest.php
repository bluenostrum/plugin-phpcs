<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Sniffs\Formatting;

use Bluenostrum\Helpers\TokenStack;
use Bluenostrum\Sniffs\Formatting\AssignmentAlignmentSniff;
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
use function sprintf;

#[CoversClass(AssignmentAlignmentSniff::class)]
#[CoversClass(TokenStack::class)]
final class AssignmentAlignmentSniffTest extends TestCase
{
    private const string SNIFF_CODE = 'Bluenostrum.Formatting.AssignmentAlignment';

    /** The sniff that aligns the groups this one separates, as the standard configures it. */
    private const string ALIGNMENT = 'Generic.Formatting.MultipleStatementAlignment';

    private const string FIXTURE_DIR = __DIR__ . '/../../Fixture/AssignmentAlignment/';

    /** @return iterable<string, array{string}> */
    public static function fixerProvider(): iterable
    {
        yield 'an assignment too wide for the one above' => ['Wide.inc'];
        yield 'a run that spreads, one group after another, compound operators included' => ['Spreading.inc'];
        yield 'groups split from the start of the run, each starting afresh' => ['Regroup.inc'];
    }

    /**
     * Every message the sniff raises for a fixture, with its line, in file order.
     *
     * @return list<array{int, string}>
     */
    private function messages(string $fixture): array
    {
        /** @var array<int, array<int, list<array{message: string, source: string, fixable: bool}>>> $allErrors */
        $allErrors = $this->processFixture($fixture, self::SNIFF_CODE)->getErrors();
        $messages  = [];

        foreach ($allErrors as $line => $columns) {
            foreach ($columns as $errors) {
                foreach ($errors as $error) {
                    Assert::assertSame(self::SNIFF_CODE . '.BlankLineRequired', $error['source']);
                    Assert::assertTrue($error['fixable']);

                    $messages[] = [$line, $error['message']];
                }
            }
        }

        return $messages;
    }

    private function processFixture(string $fixture, string $sniffs): LocalFile
    {
        $config = new Config([
            '--standard=' . dirname(__DIR__, 3) . '/src/Bluenostrum',
            '--sniffs=' . $sniffs,
        ]);

        $localFile = new LocalFile(self::FIXTURE_DIR . $fixture, new Ruleset($config), $config);
        $localFile->process();

        return $localFile;
    }

    #[TestDox('Assignments aligned within 2 spaces, apart, in another scope, in parentheses or chained pass')]
    public function testAcceptsAssignmentsTheAlignmentKeepsWithinTwoSpaces(): void
    {
        Assert::assertSame([], $this->messages('Correct.inc'));
    }

    #[DataProvider('fixerProvider')]
    #[TestDox('With the alignment sniff, the fix puts a blank line before each new group: $_dataName')]
    public function testFixSeparatesEachGroup(string $fixture): void
    {
        $localFile = $this->processFixture($fixture, self::SNIFF_CODE . ',' . self::ALIGNMENT);
        $localFile->fixer->fixFile();

        Assert::assertSame(
            file_get_contents(self::FIXTURE_DIR . $fixture . '.fixed'),
            $localFile->fixer->getContents(),
        );
    }

    #[TestDox('Reporting leaves the content untouched')]
    public function testReportingLeavesContentUntouched(): void
    {
        Assert::assertSame(
            file_get_contents(self::FIXTURE_DIR . 'Wide.inc'),
            $this->processFixture('Wide.inc', self::SNIFF_CODE)->fixer->getContents(),
        );
    }

    #[TestDox('Each assignment that starts a new group is reported, naming its operator')]
    public function testReportsEachAssignmentStartingAGroup(): void
    {
        $message = 'Aligning this assignment with those above it would take more than 2 spaces before "%s":'
            . ' separate it with a blank line.';

        Assert::assertSame(
            [
                [9, sprintf($message, '=')],
                [10, sprintf($message, '=')],
                [11, sprintf($message, '=')],
                [12, sprintf($message, '=')],
                [13, sprintf($message, '.=')],
                [14, sprintf($message, '=')],
            ],
            $this->messages('Spreading.inc'),
        );
        Assert::assertSame([[8, sprintf($message, '=')]], $this->messages('Wide.inc'));
        Assert::assertSame([[8, sprintf($message, '=')], [12, sprintf($message, '=')]], $this->messages('Regroup.inc'));
    }
}
