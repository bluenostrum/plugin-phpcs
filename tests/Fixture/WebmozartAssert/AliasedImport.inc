<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

use Webmozart\Assert\Assert as WebmozartAssert;

final class AliasedImport
{
    public function check(string $value): void
    {
        WebmozartAssert::string($value, 'Called through the alias');

        Assert::string($value, 'Not imported under this name');
    }
}
