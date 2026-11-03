<?php

declare(strict_types=1);

final class Correct
{
    public const int LIMIT = 3;
    public const int OFFSET = 1;

    private int $count = 0;
    private int $total = 0;

    public function run(array $lines): int
    {
        $directory = getcwd();

        $root = realpath($directory);

        for ($i = 0; $i < self::LIMIT; $i++) {
            $this->count += $i;
        }

        while (($line = array_shift($lines)) !== null) {
            printf('%s', $line);
            printf('%s', $root);
        }

        printf('%s', $value = 'argument');
        $this->total++;
        $this->count === $this->total;

        $last = $this->count;

        return $last;
    }
}
