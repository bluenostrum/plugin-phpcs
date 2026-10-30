<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumCaseSpacing;

enum Status: string
{
    case ACTIVE = 'active';
    #[Deprecated]case DONE = 'done';
    /** The legacy case. */case LEGACY = 'legacy';
    #[Deprecated]
    #[Internal]#[Hidden]case HIDDEN = 'hidden';
}
