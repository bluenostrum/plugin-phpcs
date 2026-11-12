<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

use Webmozart\Assert\Assert;

final class SpacedDoubleColon
{
    public function check(string $value): void
    {
        Assert ::string($value, 'Spaced before the double colon');

        $length = 1;
    }
}
