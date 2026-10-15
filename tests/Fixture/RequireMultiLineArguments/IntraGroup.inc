<?php

declare(strict_types=1);

final class IntraGroup
{
    #[Assert\Length(min: 4, max: 20), Assert\NotBlank]
    public string $value;
}
