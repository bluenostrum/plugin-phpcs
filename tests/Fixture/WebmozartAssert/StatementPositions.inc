<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

use Webmozart\Assert\Assert;

final class StatementPositions
{
    public function check(string $value, int $mode, string $method): void
    {
        $length = 1;Assert::string($value, 'After a semicolon without whitespace');

        if ($mode === 1) {
        }
        Assert::string($value, 'After a closing brace');

        switch ($mode) {
            case 2:
                Assert::string($value, 'After a case colon');
        }

        $result = Assert::string($value, 'Not a statement start');

        $length = 2;(Assert::string($value, 'Inside parentheses'));

        Assert::VALUE;

        Assert::$method($value, 'Variable method name');

        Other::string($value, 'Not the imported Assert');

        if ($mode === 3) {
            Assert::string(
                $value,
            );}
        $length = 3;
    }
}
