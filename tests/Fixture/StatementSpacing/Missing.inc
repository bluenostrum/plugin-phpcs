<?php

declare(strict_types=1);

final class Missing
{
    private array $items = [];

    public function run(): void
    {
        $directory = getcwd();
        $root = realpath($directory);
        $this->items['root'] = $root;
        $this->items[] .= 'x';
        printf('%s', $root);
        $name = basename($root); // the last segment
        if ($name === '') {
            return;
        }

        $callback = static function (): int {
            return 1;
        };
        // what the callback returns
        $result = $callback();
        /** @var int $other */
        $other = $result;
        echo $other;

        array_map(static function (int $value): int {
            $double = $value * 2;
            return $double;
        }, [1]);
    }

    public function calls(): void
    {
        $this->reset();
        $this->items = [];
        self::log('reset');
        Missing::log('again');
        $this?->reset();
        $this
            ->reset()
            ->reset();
        printf('%s', 'done');
        printf('%s', 'twice');
    }
}
