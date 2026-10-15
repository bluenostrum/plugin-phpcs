<?php

declare(strict_types=1);

#[ORM\UniqueConstraint(name: 'uniq_accounts_name', columns: ['name'])]
final class SingleLine
{
    #[Assert\Length(min: 4, max: 20)]
    public string $named;

    #[DataProviderExternal(Provider::class, 'cases')]
    public string $positional;

    #[ORM\JoinColumn(name: 'account_id', nullable: false, onDelete: 'CASCADE')]
    public string $three;

    #[ORM\Column(type: 'json', options: ['default' => '{}', 'jsonb' => true])]
    public array $nestedArray;

    #[Assert\Length(min: 4, max: 20,)]
    public string $trailingComma;

    #[Assert\Length(min: 4, max: 20)]
    #[Groups(['read', 'write'])]
    public string $singleArrayArgument;

    public function __construct(
        #[Assert\Length(min: 4, max: 20)]
        public readonly string $promoted,
    ) {
    }
}
