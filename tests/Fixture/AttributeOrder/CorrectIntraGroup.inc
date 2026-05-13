<?php

declare(strict_types=1);

final class CorrectIntraGroup
{
    #[Alpha, Beta, Gamma]
    public function foo(): void
    {
    }
}
