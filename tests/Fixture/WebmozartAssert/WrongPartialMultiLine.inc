<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

use Webmozart\Assert\Assert;

final class WrongPartialMultiLine
{
    public function check(string $value): void
    {
        Assert::string($value,
            'First argument on the opening line',
        );

        Assert::string(
            $value, 'Two arguments on one line',
        );

        Assert::string(
            $value,
            'Closing parenthesis on the last argument line',);

        Assert::string(
            $value,
            'No trailing comma'
        );
    }
}
