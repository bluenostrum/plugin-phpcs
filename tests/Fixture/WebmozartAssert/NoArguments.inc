<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

use Webmozart\Assert\Assert;

final class NoArguments
{
    public function check(): void
    {
        Assert::true();
        $length = 1;
    }
}
