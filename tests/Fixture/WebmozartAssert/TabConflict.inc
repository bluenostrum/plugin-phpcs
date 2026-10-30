<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Fixture\WebmozartAssert;

use Webmozart\Assert\Assert;

final class TabConflict
{
	public function check(string $value): void
	{
		Assert::string(
			$value, 'Fixed together with the tab indent');
	}
}
