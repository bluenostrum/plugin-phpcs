<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumCaseUppercase;

enum Status: string
{
    case Active = 'active';
    case inProgress = 'in-progress';
}

enum Suit
{
    case Hearts;
}
