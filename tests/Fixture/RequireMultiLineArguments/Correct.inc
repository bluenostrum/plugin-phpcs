<?php

declare(strict_types=1);

#[ORM\Entity]
#[ORM\UniqueConstraint(
    name: 'uniq_accounts_name',
    columns: ['name'],
)]
final class Correct
{
    #[ORM\Column]
    public string $plain;

    #[ORM\Column(type: 'string')]
    public string $single;

    #[Assert\Length(
        min: 4,
        max: 20,
    )]
    public string $named;

    #[DataProviderExternal(
        Provider::class,
        'cases',
    )]
    #[ORM\JoinColumn(
        name: 'account_id',
        nullable: false,
        onDelete: 'CASCADE',
    )]
    public string $positional;

    #[ORM\OneToMany(
        targetEntity: Preference::class,
        mappedBy: 'account',
        cascade: [
            'persist',
            'remove',
        ],
    )]
    public array $nested;

    #[Route(path: '/{id}')]
    public function single(#[Assert\Range(min: 1)] int $id): void
    {
    }

    public function empty(#[Foo()] int $id): void
    {
    }
}
