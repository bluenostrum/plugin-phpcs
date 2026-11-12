<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumCaseUppercase;

enum Status: string
{
    case low = 'low';

    case = 'none';
}
