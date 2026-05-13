<?php

declare(strict_types=1);

final readonly class FactoryAfterPublic
{
    private function __construct(
        private string $value,
    ) {
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public static function create(string $value): self
    {
        return new self(value: $value);
    }
}
