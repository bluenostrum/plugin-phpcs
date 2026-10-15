<?php

declare(strict_types=1);

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cars')]
#[ORM\UniqueConstraint(name: self::SERIAL_NUMBER_CONSTRAINT, columns: [Car::SERIAL_NUMBER_COLUMN])]
final class CorrectQualifiedWithConstantArguments
{
    public const string SERIAL_NUMBER_CONSTRAINT = 'uniq_car_serial_number';
}
