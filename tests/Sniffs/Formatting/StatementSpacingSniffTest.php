<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Sniffs\Formatting;

use Bluenostrum\Helpers\TokenStack;
use Bluenostrum\Sniffs\Formatting\StatementSpacingSniff;
use PHP_CodeSniffer\Config;
use PHP_CodeSniffer\Files\DummyFile;
use PHP_CodeSniffer\Files\LocalFile;
use PHP_CodeSniffer\Ruleset;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

use function dirname;
use function file_get_contents;

#[CoversClass(StatementSpacingSniff::class)]
#[CoversClass(TokenStack::class)]
final class StatementSpacingSniffTest extends TestCase
{
    private const string SNIFF_CODE = 'Bluenostrum.Formatting.StatementSpacing';

    private const string FIXTURE_DIR = __DIR__ . '/../../Fixture/StatementSpacing/';

    private const string ASSIGNMENT = 'An assignment must be followed by a blank line before the next statement.';

    private const string METHOD_CALL = 'A method call must be followed by a blank line before the next statement.';

    private function config(): Config
    {
        return new Config([
            '--standard=' . dirname(__DIR__, 3) . '/src/Bluenostrum',
            '--sniffs=' . self::SNIFF_CODE,
        ]);
    }

    /**
     * The lines the sniff reports on, in file order, each with the kind of statement its message
     * names; each error checked to be the sniff's fixable one.
     *
     * @return list<array{int, string}>
     */
    private function lines(LocalFile|DummyFile $file): array
    {
        /** @var array<int, array<int, list<array{message: string, source: string, fixable: bool}>>> $allErrors */
        $allErrors = $file->getErrors();

        $lines = [];

        foreach ($allErrors as $line => $columns) {
            foreach ($columns as $errors) {
                foreach ($errors as $error) {
                    Assert::assertSame(
                        [self::SNIFF_CODE . '.' . StatementSpacingSniff::CODE_BLANK_LINE_AFTER, true],
                        [$error['source'], $error['fixable']],
                    );

                    $lines[] = [$line, $error['message']];
                }
            }
        }

        return $lines;
    }

    private function processFixture(string $fixture): LocalFile
    {
        $config = $this->config();

        $localFile = new LocalFile(self::FIXTURE_DIR . $fixture, new Ruleset($config), $config);

        $localFile->process();

        return $localFile;
    }

    #[TestDox('A file ending in an assignment, with no statement after it, passes')]
    public function testAcceptsAnAssignmentEndingTheFile(): void
    {
        $config = $this->config();

        $file = new DummyFile("<?php\n\$value = 1;\n", new Ruleset($config), $config);

        $file->process();

        Assert::assertSame([], $this->lines($file));
    }

    #[TestDox('Assignments a blank line apart, inside parentheses, last in a block, and declarations pass')]
    public function testAcceptsSeparatedAssignments(): void
    {
        Assert::assertSame([], $this->lines($this->processFixture('Correct.inc')));
    }

    #[TestDox('The fix puts a blank line after each assignment, after a comment on its line')]
    public function testFixSeparatesEachAssignment(): void
    {
        $localFile = $this->processFixture('Missing.inc');

        $localFile->fixer->fixFile();

        Assert::assertSame(
            file_get_contents(self::FIXTURE_DIR . 'Missing.inc.fixed'),
            $localFile->fixer->getContents(),
        );
    }

    #[TestDox('Reporting leaves the content untouched')]
    public function testReportingLeavesContentUntouched(): void
    {
        Assert::assertSame(
            file_get_contents(self::FIXTURE_DIR . 'Missing.inc'),
            $this->processFixture('Missing.inc')->fixer->getContents(),
        );
    }

    #[TestDox('An assignment to a key a call gives, and a call spaced from its semicolon, are reported too')]
    public function testReportsAnAssignmentAfterAParenthesisAndASpacedCall(): void
    {
        $config = $this->config();

        $file = new DummyFile(
            "<?php\n\$items[key()] = 1;\n\$object->call() ;\n\$other = 2;\n",
            new Ruleset($config),
            $config,
        );

        $file->process();

        Assert::assertSame([[2, self::ASSIGNMENT], [3, self::METHOD_CALL]], $this->lines($file));
    }

    #[TestDox('An assignment written without spaces around its operator is reported too')]
    public function testReportsAnAssignmentWithoutSpaces(): void
    {
        $config = $this->config();

        $file = new DummyFile("<?php\n\$value=1;\n\$other=2;\n", new Ruleset($config), $config);

        $file->process();

        Assert::assertSame([[2, self::ASSIGNMENT]], $this->lines($file));
    }

    #[TestDox('Each assignment or method call followed by a statement on the next line is reported, naming which')]
    public function testReportsEachStatementWithoutABlankLineAfter(): void
    {
        Assert::assertSame(
            [
                [11, self::ASSIGNMENT],
                [12, self::ASSIGNMENT],
                [13, self::ASSIGNMENT],
                [14, self::ASSIGNMENT],
                [16, self::ASSIGNMENT],
                [21, self::ASSIGNMENT],
                [25, self::ASSIGNMENT],
                [27, self::ASSIGNMENT],
                [31, self::ASSIGNMENT],
                [38, self::METHOD_CALL],
                [39, self::ASSIGNMENT],
                [40, self::METHOD_CALL],
                [41, self::METHOD_CALL],
                [42, self::METHOD_CALL],
                [43, self::METHOD_CALL],
            ],
            $this->lines($this->processFixture('Missing.inc')),
        );
    }
}
