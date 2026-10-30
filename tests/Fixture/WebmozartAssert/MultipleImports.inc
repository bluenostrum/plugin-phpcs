<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

use Webmozart\Assert\Assert, Foo\Bar;
use Foo\Baz as Qux;

final class MultipleImports
{
    public function check(string $value): void
    {
        Assert::string($value, 'Imported in a statement with several names');
    }
}
