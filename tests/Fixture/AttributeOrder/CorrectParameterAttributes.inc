<?php

declare(strict_types=1);

final class CorrectParameterAttributes
{
    public function __construct(
        #[Alpha]
        #[Beta]
        private string $name,
    ) {
    }
}
