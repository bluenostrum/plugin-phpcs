<?php

declare(strict_types=1);

final class Closure
{
    #[Assert\Callback(#[Pure, Deprecated] static function (int $a, int $b): void { echo $a, $b; }, 'validate')]
    public string $value;
}
