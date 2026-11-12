<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumCaseOrder;

enum Status: string
{
    case ZETA = 'zeta';

    case = 'none';

    case ALPHA = 'alpha';
}
