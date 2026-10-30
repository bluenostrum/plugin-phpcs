<?php

declare(strict_types=1);

final class WrongIntraGroupWithMultiLineArguments
{
    #[Beta(first: 1, second: 2), Alpha]
    public function foo(): void
    {
    }
}
