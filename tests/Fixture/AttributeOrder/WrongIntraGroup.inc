<?php

declare(strict_types=1);

final class WrongIntraGroup
{
    #[Gamma, Alpha, Beta]
    public function foo(): void
    {
    }
}
