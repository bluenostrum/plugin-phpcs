<?php

declare(strict_types=1);

abstract class WithModifiers
{
    /** Zeta. */
    final public function zeta(): void
    {
    }

    /** Theta. */
    abstract protected function theta(): void;

    /** Epsilon. */
    private static function epsilon(): void
    {
    }

    /** Alpha. */
    public function alpha(): void
    {
    }
}
