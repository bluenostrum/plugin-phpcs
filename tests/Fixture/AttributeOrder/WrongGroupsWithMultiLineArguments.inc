<?php

declare(strict_types=1);

final class WrongGroupsWithMultiLineArguments
{
    #[Beta(first: 1, second: 2)]
    #[Alpha]
    public function foo(): void
    {
    }
}
