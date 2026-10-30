<?php

declare(strict_types=1);

final class CaseInsensitiveCorrect
{
    public function apple(): void
    {
    }

    public function Banana(): void
    {
    }
}

final class CaseInsensitiveWrong
{
    public function Banana(): void
    {
    }

    public function apple(): void
    {
    }
}
