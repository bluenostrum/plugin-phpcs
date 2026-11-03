<?php

declare(strict_types=1);

function wide(): void
{
    $directory = getcwd();
    $root      = is_string($directory) ? realpath($directory) : false;
}
