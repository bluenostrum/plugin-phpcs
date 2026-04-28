<?php

declare(strict_types=1);

final readonly class CorrectOrder
{
    public function __construct(
        private string $value,
    ) {
    }

    public function alpha(): string
    {
        return 'alpha';
    }

    public function beta(): string
    {
        return 'beta';
    }

    public static function create(string $value): self
    {
        return new self(value: $value);
    }

    protected function deltaProtected(): void
    {
    }

    protected function epsilonProtected(): void
    {
    }

    public static function fromString(string $value): self
    {
        return new self(value: $value);
    }

    public function gamma(): void
    {
    }

    private function zetaPrivate(): void
    {
    }
}
