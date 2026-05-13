<?php

declare(strict_types=1);

final readonly class PrivateBeforePublic
{
    public function __construct(
        private string $value,
    ) {
    }

    private function secret(): void
    {
    }

    public function visible(): void
    {
    }
}
