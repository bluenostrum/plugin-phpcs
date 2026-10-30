<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

use Webmozart\Assert\Assert;

final class TabIndented
{
	public function check(string $value): void
	{
		Assert::string($value, 'Indented with tabs');
	}
}
