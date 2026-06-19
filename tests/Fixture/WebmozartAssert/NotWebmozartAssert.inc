<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

use PHPUnit\Framework\Assert;

final class NotWebmozartAssert
{
    public function check(string $value): void
    {
        Assert::assertSame('expected', $value);
        doSomething();
    }
}
