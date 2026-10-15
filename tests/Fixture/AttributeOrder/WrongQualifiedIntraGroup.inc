<?php

declare(strict_types=1);

use Doctrine\ORM\Mapping as ORM;

final class WrongQualifiedIntraGroup
{
    #[ORM\JoinColumn(name: self::COLUMN, referencedColumnName: Car::ID_COLUMN), ORM\Id, ORM\Column(type: 'string')]
    public string $name;
}
