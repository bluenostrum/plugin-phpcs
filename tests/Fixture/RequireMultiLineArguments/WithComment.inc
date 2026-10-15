<?php

declare(strict_types=1);

final class WithComment
{
    #[Assert\Length(min: 4, /* inclusive */ max: 20)]
    public string $value;
}
