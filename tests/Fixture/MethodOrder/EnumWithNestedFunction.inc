<?php

declare(strict_types=1);

enum EnumWithNestedFunction: string
{
    case Alpha = 'alpha';

    public function zeta(): void
    {
        function nested(): void
        {
        }
    }

    public function beta(): void
    {
    }
}
