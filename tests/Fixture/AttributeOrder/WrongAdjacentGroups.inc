<?php

declare(strict_types=1);

final class WrongAdjacentGroups
{
    #[Gamma]#[Beta]#[Alpha]
    public function foo(): void
    {
    }
}
