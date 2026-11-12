<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumCaseOrder;

enum Status: string
{
    case BETA = 'beta';

    case ALPHA = 'alpha'
}
