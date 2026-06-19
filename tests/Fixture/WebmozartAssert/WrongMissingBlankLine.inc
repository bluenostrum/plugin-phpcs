<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

use Webmozart\Assert\Assert;

final class WrongMissingBlankLine
{
    public function __construct(string $value)
    {
        Assert::notEmpty(
            $value,
        );
        doSomething();
    }
}
