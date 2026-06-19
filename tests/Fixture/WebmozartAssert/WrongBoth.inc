<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

use Webmozart\Assert\Assert;

final class WrongBoth
{
    public function __construct(string $value)
    {
        Assert::string($value, 'Must be a string');
        $trimmed = trim($value);
    }
}
