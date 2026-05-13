<?php

declare(strict_types=1);

final class WrongMultipleGroups
{
    #[Gamma]
    #[Alpha]
    #[Beta]
    public function foo(): void
    {
    }
}
