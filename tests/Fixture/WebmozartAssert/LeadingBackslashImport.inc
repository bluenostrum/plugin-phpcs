<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

use \Webmozart\Assert\Assert;

final class LeadingBackslashImport
{
    public function check(string $value): void
    {
        Assert::string($value, 'Imported with a leading backslash');
    }
}
