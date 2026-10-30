<?php

declare(strict_types=1);

final class NestedCall
{
    #[Assert\Callback(new Callback(1, 2), 'validate')]
    public string $value;
}
