<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

use Webmozart\Assert\Assert;

final class WrongComplexArguments
{
    public function check(string $value): void
    {
        Assert::inArray($value . 'x', [1, 2], sprintf('%s, %s', $value, $value));

        Assert::true(match ($value) { 'a', 'b' => true, default => false }, 'Unexpected value');
    }
}
