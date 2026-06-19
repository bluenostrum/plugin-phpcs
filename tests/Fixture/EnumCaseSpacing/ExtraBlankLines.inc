<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\EnumCaseSpacing;

enum Status: string
{
    case ACTIVE = 'active';



    case DONE = 'done';


    case IN_PROGRESS = 'in-progress';
}
