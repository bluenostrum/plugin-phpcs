<?php

declare(strict_types=1);

use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'cars')]
#[ORM\Entity]
final class WrongQualifiedGroups
{
}
