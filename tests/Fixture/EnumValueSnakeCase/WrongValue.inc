<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumValueSnakeCase;

enum Status: string
{
    case ACTIVE = 'Active';
    case IN_PROGRESS = 'in-progress';
    case DONE = 'done';
    case TRAILING = 'trailing_';
    case UNSPACED ='Unspaced';
}

enum Inline: string {case FIRST = 'First';}
