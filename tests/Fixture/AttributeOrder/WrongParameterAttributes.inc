<?php

declare(strict_types=1);

final class WrongParameterAttributes
{
    public function __construct(
        #[Beta]
        #[Alpha]
        private string $name,
    ) {
    }
}
