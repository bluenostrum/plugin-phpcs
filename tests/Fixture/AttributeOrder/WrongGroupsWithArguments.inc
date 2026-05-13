<?php

declare(strict_types=1);

final class WrongGroupsWithArguments
{
    #[TestDox('it works')]
    #[DataProvider('provider')]
    #[CoversClass(Foo::class)]
    public function testFoo(): void
    {
    }
}
