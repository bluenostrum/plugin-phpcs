<?php

declare(strict_types=1);

final class WrongPropertyAttributes
{
    #[Beta]
    #[Alpha]
    public string $name;
}
