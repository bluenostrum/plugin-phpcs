<?php

declare(strict_types=1);

final class ArrowFunction
{
    #[Assert\Callback(static fn (int $a, int $b): array => [$a, $b], 'validate')]
    public string $first;

    #[Assert\Callback('validate', static fn (int $a, int $b): int => $a + $b)]
    public string $last;
}
