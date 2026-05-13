<?php

declare(strict_types=1);

final readonly class ConstructorNotFirst
{
    public function doSomething(): void
    {
    }

    public function __construct(
        private string $value,
    ) {
    }
}
