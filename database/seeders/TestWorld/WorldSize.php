<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

/** How much of everything one market of the test world has. */
enum WorldSize: string
{
    case Small = 'small';

    case Full = 'full';

    public function shops(): int
    {
        return $this === self::Full ? 20 : 4;
    }

    public function products(): int
    {
        return $this === self::Full ? 2000 : 80;
    }

    public function customers(): int
    {
        return $this === self::Full ? 5000 : 80;
    }

    public function orders(): int
    {
        return $this === self::Full ? 3000 : 160;
    }

    public function staff(): int
    {
        return $this === self::Full ? 30 : 8;
    }

    public function coupons(): int
    {
        return $this === self::Full ? 50 : 10;
    }

    public function campaigns(): int
    {
        return $this === self::Full ? 20 : 5;
    }

    /** Over how many days, the last of them today, its sales are spread. */
    public function days(): int
    {
        return $this === self::Full ? 120 : 45;
    }
}
