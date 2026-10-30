<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumValueSnakeCase;

final class DefaultValues
{
    public const string VALUE = 'from_constant';
}

enum Status: string
{
    case ACTIVE = 'active';
    case IN_PROGRESS = 'in_progress';
    case DONE = 'done';
    case FROM_CONSTANT = DefaultValues::VALUE;
}

enum Priority: int
{
    case LOW = 1;
    case HIGH = 2;
    case COMPARED = 'Not_Snake' <=> 'other';
}

enum Suit
{
    case HEARTS;
}
