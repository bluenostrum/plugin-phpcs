<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumCaseSpacing;

enum Status: string
{
    case ACTIVE = 'active'; // trailing
    case DONE = 'done';
    /* note */case LEGACY = 'legacy';

    case PAUSED = 'paused';case STOPPED = 'stopped';
}
