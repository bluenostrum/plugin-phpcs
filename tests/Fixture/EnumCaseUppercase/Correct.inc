<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumCaseUppercase;

enum Status: string
{
    case ACTIVE = 'active';
    case IN_PROGRESS = 'in-progress';
}

enum Suit
{
    case HEARTS;
    case SPADES;
}
