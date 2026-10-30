<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

final class FullyQualified
{
    public function check(string $value): void
    {
        \Webmozart\Assert\Assert::string($value, 'Must be a string');
        doSomething();

        Assert::string($value, 'Short name that is not imported');
    }
}
