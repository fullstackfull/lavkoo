<?php

namespace App\Services\Payments\Bnpl\Providers;

/** The countries an order may be of at Tamara, and the money of each (docs.tamara.co/reference/createcheckoutsession, read 2027-01-01). */
enum TamaraCountry: string
{
    case SAUDI_ARABIA = 'SA';

    case EMIRATES = 'AE';

    case BAHRAIN = 'BH';

    case KUWAIT = 'KW';

    case OMAN = 'OM';

    public function currency(): string
    {
        return match ($this) {
            self::SAUDI_ARABIA => 'SAR',
            self::EMIRATES => 'AED',
            self::BAHRAIN => 'BHD',
            self::KUWAIT => 'KWD',
            self::OMAN => 'OMR',
        };
    }

    public function places(): int
    {
        return match ($this) {
            self::SAUDI_ARABIA, self::EMIRATES => 2,
            self::BAHRAIN, self::KUWAIT, self::OMAN => 3,
        };
    }
}
