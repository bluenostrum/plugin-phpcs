<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumValueSnakeCase;

enum Status: string
{
    case ACTIVE = 'active';
    case IN_PROGRESS = 'in_progress';
    case DONE = 'done';
}

enum Priority: int
{
    case LOW = 1;
    case HIGH = 2;
}

enum Suit
{
    case HEARTS;
}
