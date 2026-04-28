<?php

declare(strict_types=1);

final readonly class WrongAlphabeticalOrder
{
    public function __construct(
        private string $value,
    ) {
    }

    public function zebra(): void
    {
    }

    public function apple(): void
    {
    }

    public function middle(): void
    {
    }
}
