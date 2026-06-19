<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumCaseOrder;

enum Status: string
{
    case DONE = 'done';

    case ACTIVE = 'active';

    case IN_PROGRESS = 'in-progress';
}
