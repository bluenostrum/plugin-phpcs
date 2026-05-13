<?php

declare(strict_types=1);

final readonly class WithDocblocksAndAttributes
{
    public function __construct(
        private string $value,
    ) {
    }

    /** Returns the value. */
    #[Override]
    public function getValue(): string
    {
        return $this->value;
    }

    /** Creates a new instance. */
    public static function create(string $value): self
    {
        return new self(value: $value);
    }

    /**
     * Checks equality.
     *
     * @param self $other The other instance.
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
