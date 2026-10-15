<?php

declare(strict_types=1);

final class PartialMultiLine
{
    #[Assert\Length(min: 4,
        max: 20)]
    public string $closerOnLastArgument;

    #[ORM\Column(
        type: 'string', length: 255,
    )]
    public string $twoArgumentsOnOneLine;

    #[ORM\OneToMany(targetEntity: Preference::class, cascade: [
        'persist',
        'remove',
    ])]
    public array $nestedMultiLine;

    #[ORM\OneToMany(
        targetEntity: Preference::class,
        cascade: [
                'persist',
                'remove',
            ])]
    public array $overIndentedNested;
}
