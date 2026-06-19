<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumCaseOrder;

enum Status: string
{
    /** The zebra case. */
    case ZEBRA = 'zebra';
    #[Deprecated]
    case ALPHA = 'alpha';
}
