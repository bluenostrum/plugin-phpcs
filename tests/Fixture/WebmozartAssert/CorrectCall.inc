<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

use Webmozart\Assert\Assert;

final class CorrectCall
{
    public function __construct(string $value)
    {
        Assert::greaterThan(
            $value,
            0,
            'Must be positive',
        );

        Assert::notEmpty(
            $value,
        );
    }
}
