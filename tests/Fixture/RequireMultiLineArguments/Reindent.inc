<?php

declare(strict_types=1);

final class Reindent
{
    #[ORM\OneToMany(targetEntity: Preference::class, cascade: [
        'persist',

        'remove',
    ])]
    public array $deeper;

    #[ORM\OneToMany(
        targetEntity: Preference::class,
            cascade: [
    'persist',
  'merge',
        'remove',
            ])]
    public array $shallower;
}
