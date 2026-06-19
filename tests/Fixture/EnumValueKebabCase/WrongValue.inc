<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumValueKebabCase;

enum Status: string
{
    case ACTIVE = 'Active';
    case IN_PROGRESS = 'in_progress';
    case DONE = 'done';
}
