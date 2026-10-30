<?php

declare(strict_types=1);

final class MultipleInGroup
{
    #[Assert\Length (min: 4, max: 20), Assert\NotBlank, Assert\Range(min: 1, max: 9)]
    public string $value;
}
