<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumCaseSpacing;

enum Status: string
{
    case ACTIVE = 'active';
    /** The done case. */
    case DONE = 'done';
    #[Deprecated]
    case LEGACY = 'legacy';
}
