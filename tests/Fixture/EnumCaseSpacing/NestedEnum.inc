<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumCaseSpacing;

enum Status: string
{
    case ACTIVE = 'active';

    public function inner(): void
    {
        enum Inner
        {
            case FIRST;

            case SECOND;
        }
    }

    case DONE = 'done';
}
