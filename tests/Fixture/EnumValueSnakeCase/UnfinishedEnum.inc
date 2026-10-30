<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumValueSnakeCase;

enum Status: string
{
    case ACTIVE = 'Active';
}

enum Unfinished: string
