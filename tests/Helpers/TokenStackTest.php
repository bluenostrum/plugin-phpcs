<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Helpers;

use Bluenostrum\Helpers\TokenStack;
use OutOfBoundsException;
use PHP_CodeSniffer\Config;
use PHP_CodeSniffer\Files\DummyFile;
use PHP_CodeSniffer\Ruleset;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

use function dirname;

use const T_OPEN_TAG;
use const T_STRING;
use const T_VARIABLE;
use const T_WHITESPACE;

#[CoversClass(TokenStack::class)]
final class TokenStackTest extends TestCase
{
    /** @return iterable<string, array{array<mixed>, string}> */
    public static function invalidCodeProvider(): iterable
    {
        yield 'missing' => [['content' => 'foo'], 'Token 0 has no valid "code" field.'];
        yield 'neither an integer nor a string' => [['code' => 1.5], 'Token 0 has no valid "code" field.'];
    }

    /** @return iterable<string, array{array<mixed>, string}> */
    public static function invalidContentProvider(): iterable
    {
        yield 'missing' => [['code' => T_STRING], 'Token 0 has no valid "content" field.'];
        yield 'not a string' => [['code' => T_STRING, 'content' => 1], 'Token 0 has no valid "content" field.'];
    }

    /** @return iterable<string, array{array<mixed>}> */
    public static function invalidIntegerProvider(): iterable
    {
        yield 'missing' => [['code' => T_STRING]];
        yield 'not an integer' => [['code' => T_STRING, 'line' => '3', 'column' => '5', 'level' => '1']];
    }

    /** @param array<mixed> $token */
    #[DataProvider('invalidCodeProvider')]
    #[TestDox('code() rejects a token whose code is $_dataName')]
    public function testCodeRejectsAnInvalidCode(array $token, string $message): void
    {
        $tokens = new TokenStack([$token]);

        $this->expectException(UnexpectedValueException::class);

        $this->expectExceptionMessageIs($message);

        $tokens->code(0);
    }

    #[TestDox('code() returns an integer token code')]
    public function testCodeReturnsAnIntegerCode(): void
    {
        $tokens = new TokenStack([['code' => T_STRING]]);

        Assert::assertSame(T_STRING, $tokens->code(0));
    }

    #[TestDox('code() returns a string token code')]
    public function testCodeReturnsAStringCode(): void
    {
        $tokens = new TokenStack([['code' => 'PHPCS_T_CLOSURE']]);

        Assert::assertSame('PHPCS_T_CLOSURE', $tokens->code(0));
    }

    /** @param array<mixed> $token */
    #[DataProvider('invalidIntegerProvider')]
    #[TestDox('column() rejects a token whose column is $_dataName')]
    public function testColumnRejectsAnInvalidField(array $token): void
    {
        $tokens = new TokenStack([$token]);

        $this->expectException(UnexpectedValueException::class);

        $this->expectExceptionMessageIs('Token 0 has no valid "column" field.');

        $tokens->column(0);
    }

    #[TestDox('contentBetween() concatenates the content of both ends and every token between them')]
    public function testContentBetweenConcatenatesTheRange(): void
    {
        $tokens = new TokenStack([
            ['code' => T_OPEN_TAG, 'content' => '<?php '],
            ['code' => T_VARIABLE, 'content' => '$a'],
            ['code' => T_WHITESPACE, 'content' => ' '],
            ['code' => T_STRING, 'content' => 'b'],
            ['code' => T_STRING, 'content' => 'c'],
        ]);

        Assert::assertSame('$a b', $tokens->contentBetween(1, 3));

        Assert::assertSame('b', $tokens->contentBetween(3, 3));
    }

    #[TestDox('contentBetween() returns an empty string for an empty range')]
    public function testContentBetweenOfAnEmptyRangeIsEmpty(): void
    {
        $tokens = new TokenStack([['code' => T_STRING, 'content' => 'a']]);

        Assert::assertSame('', $tokens->contentBetween(1, 0));
    }

    /** @param array<mixed> $token */
    #[DataProvider('invalidContentProvider')]
    #[TestDox('content() rejects a token whose content is $_dataName')]
    public function testContentRejectsAnInvalidContent(array $token, string $message): void
    {
        $tokens = new TokenStack([$token]);

        $this->expectException(UnexpectedValueException::class);

        $this->expectExceptionMessageIs($message);

        $tokens->content(0);
    }

    #[TestDox('content() returns the token content')]
    public function testContentReturnsTheContent(): void
    {
        $tokens = new TokenStack([['code' => T_STRING, 'content' => 'foo']]);

        Assert::assertSame('foo', $tokens->content(0));
    }

    #[TestDox('exists() tells whether a token sits at the position')]
    public function testExistsTellsWhetherATokenSitsAtThePosition(): void
    {
        $tokens = new TokenStack([['code' => T_STRING], 'not a token']);

        Assert::assertTrue($tokens->exists(0));

        Assert::assertFalse($tokens->exists(1));

        Assert::assertFalse($tokens->exists(2));

        Assert::assertFalse($tokens->exists(-1));
    }

    #[TestDox('findPointer() returns null when the field is missing or not an integer')]
    public function testFindPointerReturnsNullForAMissingField(): void
    {
        $tokens = new TokenStack([['code' => T_STRING, 'scope_opener' => '4']]);

        Assert::assertNull($tokens->findPointer(0, 'scope_closer'));

        Assert::assertNull($tokens->findPointer(0, 'scope_opener'));
    }

    #[TestDox('findPointer() returns the position stored in the field')]
    public function testFindPointerReturnsThePosition(): void
    {
        $tokens = new TokenStack([['code' => T_STRING, 'scope_opener' => 4]]);

        Assert::assertSame(4, $tokens->findPointer(0, 'scope_opener'));
    }

    #[TestDox('fromFile() reads the token stack of a parsed file')]
    public function testFromFileReadsTheTokensOfTheFile(): void
    {
        $config = new Config([
            '--standard=' . dirname(__DIR__, 2) . '/src/Bluenostrum',
            '--sniffs=Bluenostrum.Enums.EnumCaseUppercase',
        ]);

        $file = new DummyFile("<?php\nfoo();\n", new Ruleset($config), $config);

        $file->parse();

        $tokens = TokenStack::fromFile($file);

        Assert::assertSame(T_STRING, $tokens->code(2));

        Assert::assertSame('foo', $tokens->content(2));

        Assert::assertSame(2, $tokens->line(2));
    }

    #[TestDox('line(), column() and level() return the integer fields of the token')]
    public function testIntegerFieldsAreReturned(): void
    {
        $tokens = new TokenStack([['code' => T_STRING, 'line' => 3, 'column' => 5, 'level' => 1]]);

        Assert::assertSame(3, $tokens->line(0));

        Assert::assertSame(5, $tokens->column(0));

        Assert::assertSame(1, $tokens->level(0));
    }

    /** @param array<mixed> $token */
    #[DataProvider('invalidIntegerProvider')]
    #[TestDox('level() rejects a token whose level is $_dataName')]
    public function testLevelRejectsAnInvalidField(array $token): void
    {
        $tokens = new TokenStack([$token]);

        $this->expectException(UnexpectedValueException::class);

        $this->expectExceptionMessageIs('Token 0 has no valid "level" field.');

        $tokens->level(0);
    }

    /** @param array<mixed> $token */
    #[DataProvider('invalidIntegerProvider')]
    #[TestDox('line() rejects a token whose line is $_dataName')]
    public function testLineRejectsAnInvalidField(array $token): void
    {
        $tokens = new TokenStack([$token]);

        $this->expectException(UnexpectedValueException::class);

        $this->expectExceptionMessageIs('Token 0 has no valid "line" field.');

        $tokens->line(0);
    }

    #[TestDox('pointer() rejects a token without the field')]
    public function testPointerRejectsAMissingField(): void
    {
        $tokens = new TokenStack([['code' => T_STRING]]);

        $this->expectException(UnexpectedValueException::class);

        $this->expectExceptionMessageIs('Token 0 has no valid "scope_closer" field.');

        $tokens->pointer(0, 'scope_closer');
    }

    #[TestDox('pointer() returns the position stored in the field')]
    public function testPointerReturnsThePosition(): void
    {
        $tokens = new TokenStack([['code' => T_STRING, 'scope_closer' => 9]]);

        Assert::assertSame(9, $tokens->pointer(0, 'scope_closer'));
    }

    #[TestDox('Reading a position without a token throws')]
    public function testReadingAMissingTokenThrows(): void
    {
        $tokens = new TokenStack([['code' => T_STRING]]);

        $this->expectException(OutOfBoundsException::class);

        $this->expectExceptionMessageIs('There is no token at position 1.');

        $tokens->code(1);
    }

    #[TestDox('Reading a position that holds something other than a token throws')]
    public function testReadingANonTokenThrows(): void
    {
        $tokens = new TokenStack(['not a token']);

        $this->expectException(OutOfBoundsException::class);

        $this->expectExceptionMessageIs('There is no token at position 0.');

        $tokens->content(0);
    }
}
