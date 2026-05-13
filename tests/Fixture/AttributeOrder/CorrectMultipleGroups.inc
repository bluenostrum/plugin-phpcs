<?php

declare(strict_types=1);

final class CorrectMultipleGroups
{
    #[Alpha]
    #[Beta]
    #[Gamma]
    public function foo(): void
    {
    }
}
