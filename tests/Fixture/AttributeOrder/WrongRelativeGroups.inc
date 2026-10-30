<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\AttributeOrder;

final class WrongRelativeGroups
{
    #[namespace\Beta]
    #[namespace\Alpha]
    public function foo(): void
    {
    }
}
