<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Configuration;

use Bluenostrum\Configuration\MessageCode;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[CoversClass(MessageCode::class)]
final class MessageCodeTest extends TestCase
{
    #[TestDox("A code's chain runs from the code itself up to its standard")]
    public function testChainsACodeUpToItsStandard(): void
    {
        Assert::assertSame(
            [
                'Generic.Files.LineLength.TooLong',
                'Generic.Files.LineLength',
                'Generic.Files',
                'Generic',
            ],
            MessageCode::chain('Generic.Files.LineLength.TooLong'),
        );

        Assert::assertSame(['Generic'], MessageCode::chain('Generic'));
    }

    #[TestDox('A sniff or message code belongs to its sniff; a standard, a category or a numeric key to none')]
    public function testFindsTheSniffOfACode(): void
    {
        Assert::assertSame('Generic.Files.LineLength', MessageCode::sniff('Generic.Files.LineLength.TooLong'));

        Assert::assertSame('Generic.Files.LineLength', MessageCode::sniff('Generic.Files.LineLength'));

        Assert::assertNull(MessageCode::sniff('Generic.Files'));

        Assert::assertNull(MessageCode::sniff('Generic'));

        Assert::assertNull(MessageCode::sniff(2024));
    }
}
