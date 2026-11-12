<?php

declare(strict_types=1);

namespace Bluenostrum\Tests\Composer;

/**
 * What a command run in process left: its status, the command lines it ran the tool with, the
 * XDEBUG_MODE the tool ran under, the tool's output, and what the command wrote.
 */
final readonly class Ran
{
    /** @param list<string|non-empty-list<string>> $commands */
    public function __construct(
        public int $status,
        public array $commands,
        public string|false $xdebugMode,
        public string $tool,
        public string $messages,
    ) {
    }
}
