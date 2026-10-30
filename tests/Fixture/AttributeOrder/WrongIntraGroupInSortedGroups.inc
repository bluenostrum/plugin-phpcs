<?php

declare(strict_types=1);

final class WrongIntraGroupInSortedGroups
{
    #[Alpha]
    #[Gamma, Beta]
    public function foo(): void
    {
    }
}
