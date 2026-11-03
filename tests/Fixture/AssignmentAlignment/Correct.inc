<?php

declare(strict_types=1);

final class Correct
{
    private int $count = 0;
    private int $total = 0;

    public function narrow(): void
    {
        $name  = 'name';
        $names = ['names'];
        $items = [
            'item',
        ];
        $item  = 'item';

        $text  = 'a';
        $text .= 'b';
        $texts = 'c';
    }

    public function separated(): void
    {
        $directory = getcwd();

        $root = $directory;
        // A comment ends the group as well.
        $verylongname = $root;
    }

    public function scoped(): void
    {
        $directory = getcwd();

        if ($directory !== false) {
            $root = $directory;
        }

        $first = $second = 3;
        $third = $first;

        $a = 1;
        $b = $longerName = 2;

        printf('%d', $x = 1);
        $veryLongName = $x;

        while (($line = fgets(STDIN)) !== false) {
            $b = $line;
        }
    }
}
