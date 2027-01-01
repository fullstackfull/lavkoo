<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

use InvalidArgumentException;

/**
 * What one market of the test world is like: its money, how a mobile number is formed there, its towns, its tax and what a price costs there.
 *
 * Every company, person, shop, street and number made from it is invented. The town names are real, because an address form refuses others; nothing else is.
 */
final readonly class MarketProfile
{
    /**
     * `price` is how many units of the market's money a thing of one unit costs, `coin` the step its prices are rounded to, in the smallest unit. `mobile` is
     * the beginnings a mobile number may have and how many digits it has without the country's code. `postal` is how many digits a postal code has, five where it is not
     * said and none at 0. The tax is a test figure and no statement of any law.
     */
    private const MARKETS = [
        'SA' => ['name' => 'Saudi Arabia', 'arabic' => 'السعودية', 'currency' => 'SAR', 'decimals' => 2, 'price' => 1.0, 'coin' => 25, 'dial' => '966', 'mobile' => ['50', '53', '55'], 'digits' => 9, 'tax' => 15, 'timezone' => 'Asia/Riyadh',
            'towns' => ['Riyadh' => 'الرياض', 'Jeddah' => 'جدة', 'Dammam' => 'الدمام', 'Madinah' => 'المدينة المنورة', 'Abha' => 'أبها']],
        'AE' => ['name' => 'United Arab Emirates', 'arabic' => 'الإمارات', 'currency' => 'AED', 'decimals' => 2, 'price' => 1.0, 'coin' => 25, 'dial' => '971', 'mobile' => ['50', '52', '55'], 'digits' => 9, 'tax' => 5, 'timezone' => 'Asia/Dubai',
            'towns' => ['Abu Dhabi' => 'أبوظبي', 'Dubai' => 'دبي', 'Sharjah' => 'الشارقة', 'Al Ain' => 'العين', 'Ajman' => 'عجمان']],
        'KW' => ['name' => 'Kuwait', 'arabic' => 'الكويت', 'currency' => 'KWD', 'decimals' => 3, 'price' => 0.082, 'coin' => 5, 'dial' => '965', 'mobile' => ['5', '6', '9'], 'digits' => 8, 'tax' => 0, 'timezone' => 'Asia/Kuwait',
            'towns' => ['Kuwait City' => 'مدينة الكويت', 'Hawalli' => 'حولي', 'Salmiya' => 'السالمية', 'Farwaniya' => 'الفروانية', 'Jahra' => 'الجهراء']],
        'QA' => ['name' => 'Qatar', 'arabic' => 'قطر', 'currency' => 'QAR', 'decimals' => 2, 'price' => 1.0, 'coin' => 25, 'dial' => '974', 'mobile' => ['33', '55', '66'], 'digits' => 8, 'tax' => 0, 'timezone' => 'Asia/Qatar',
            'towns' => ['Doha' => 'الدوحة', 'Al Rayyan' => 'الريان', 'Al Wakrah' => 'الوكرة', 'Al Khor' => 'الخور', 'Lusail' => 'لوسيل']],
        'BH' => ['name' => 'Bahrain', 'arabic' => 'البحرين', 'currency' => 'BHD', 'decimals' => 3, 'price' => 0.1, 'coin' => 5, 'dial' => '973', 'mobile' => ['33', '36', '39'], 'digits' => 8, 'tax' => 10, 'timezone' => 'Asia/Bahrain',
            'towns' => ['Manama' => 'المنامة', 'Muharraq' => 'المحرق', 'Riffa' => 'الرفاع', 'Isa Town' => 'مدينة عيسى', 'Sitra' => 'سترة']],
        'OM' => ['name' => 'Oman', 'arabic' => 'عُمان', 'currency' => 'OMR', 'decimals' => 3, 'price' => 0.103, 'coin' => 5, 'dial' => '968', 'mobile' => ['92', '95', '99'], 'digits' => 8, 'tax' => 5, 'timezone' => 'Asia/Muscat',
            'towns' => ['Muscat' => 'مسقط', 'Salalah' => 'صلالة', 'Sohar' => 'صحار', 'Nizwa' => 'نزوى', 'Sur' => 'صور']],
        'EG' => ['name' => 'Egypt', 'arabic' => 'مصر', 'currency' => 'EGP', 'decimals' => 2, 'price' => 13.0, 'coin' => 500, 'dial' => '20', 'mobile' => ['10', '11', '12', '15'], 'digits' => 10, 'postal' => 7, 'tax' => 14, 'timezone' => 'Africa/Cairo',
            'towns' => ['Cairo' => 'القاهرة', 'Alexandria' => 'الإسكندرية', 'Giza' => 'الجيزة', 'Mansoura' => 'المنصورة', 'Aswan' => 'أسوان']],
        'SY' => ['name' => 'Syria', 'arabic' => 'سوريا', 'currency' => 'SYP', 'decimals' => 2, 'price' => 3000.0, 'coin' => 50000, 'dial' => '963', 'mobile' => ['93', '94', '99'], 'digits' => 9, 'postal' => 0, 'tax' => 0, 'timezone' => 'Asia/Damascus',
            'towns' => ['Damascus' => 'دمشق', 'Aleppo' => 'حلب', 'Homs' => 'حمص', 'Latakia' => 'اللاذقية', 'Hama' => 'حماة']],
        'IQ' => ['name' => 'Iraq', 'arabic' => 'العراق', 'currency' => 'IQD', 'decimals' => 2, 'price' => 350.0, 'coin' => 25000, 'dial' => '964', 'mobile' => ['75', '77', '78'], 'digits' => 10, 'tax' => 0, 'timezone' => 'Asia/Baghdad',
            'towns' => ['Baghdad' => 'بغداد', 'Basra' => 'البصرة', 'Mosul' => 'الموصل', 'Erbil' => 'أربيل', 'Najaf' => 'النجف']],
        'IT' => ['name' => 'Italy', 'arabic' => 'إيطاليا', 'currency' => 'EUR', 'decimals' => 2, 'price' => 0.25, 'coin' => 10, 'dial' => '39', 'mobile' => ['333', '347', '392'], 'digits' => 10, 'tax' => 22, 'timezone' => 'Europe/Rome',
            'towns' => ['Milano' => 'ميلانو', 'Roma' => 'روما', 'Torino' => 'تورينو', 'Bologna' => 'بولونيا', 'Napoli' => 'نابولي']],
        'FR' => ['name' => 'France', 'arabic' => 'فرنسا', 'currency' => 'EUR', 'decimals' => 2, 'price' => 0.25, 'coin' => 10, 'dial' => '33', 'mobile' => ['61', '62', '75'], 'digits' => 9, 'tax' => 20, 'timezone' => 'Europe/Paris',
            'towns' => ['Paris' => 'باريس', 'Lyon' => 'ليون', 'Marseille' => 'مرسيليا', 'Nice' => 'نيس', 'Lille' => 'ليل']],
    ];

    /** @param array<string, string> $towns the name in Arabic by the name in English
     *  @param list<string> $mobileBeginnings */
    private function __construct(
        public string $code,
        public string $name,
        public string $arabicName,
        public string $currency,
        public int $decimals,
        public float $priceOfOne,
        public int $coin,
        public string $diallingCode,
        public array $mobileBeginnings,
        public int $mobileDigits,
        public int $postalDigits,
        public int $taxPercent,
        public string $timezone,
        public array $towns,
    ) {
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::MARKETS);
    }

    public static function of(string $code): self
    {
        $market = self::MARKETS[$code] ?? throw new InvalidArgumentException("The test world has no market {$code}. It has " . implode(', ', self::codes()) . '.');

        return new self(
            code: $code, name: $market['name'], arabicName: $market['arabic'], currency: $market['currency'], decimals: $market['decimals'], priceOfOne: $market['price'], coin: $market['coin'],
            diallingCode: $market['dial'], mobileBeginnings: $market['mobile'], mobileDigits: $market['digits'], postalDigits: $market['postal'] ?? 5, taxPercent: $market['tax'], timezone: $market['timezone'], towns: $market['towns'],
        );
    }

    /** What something that costs this many riyals costs here, in the smallest unit of the market's money and on one of its coins. */
    public function priceOf(float $inRiyals): int
    {
        return max($this->coin, (int) round($inRiyals * $this->priceOfOne * 10 ** $this->decimals / $this->coin) * $this->coin);
    }

    /** An amount of smallest units, as the database keeps it. */
    public function written(int $units): string
    {
        return sprintf('%s%d.%0' . $this->decimals . 'd', $units < 0 ? '-' : '', intdiv(abs($units), 10 ** $this->decimals), abs($units) % 10 ** $this->decimals);
    }

    /** A share of an amount, in the smallest unit, a half going up. */
    public function percentOf(int $units, float $percent): int
    {
        return (int) round($units * $percent / 100);
    }

    /** A mobile number of the right form for the market, put together here and never written out: the zeros in its middle are how it is told to be invented. */
    public function mobile(int $line): string
    {
        $beginning = $this->mobileBeginnings[$line % count($this->mobileBeginnings)];

        return "+{$this->diallingCode}{$beginning}" . str_pad((string) $line, $this->mobileDigits - strlen($beginning), '0', STR_PAD_LEFT);
    }

    /** @return array{city: string, city_in_arabic: string, address: string, zip: ?string} */
    public function address(int $number): array
    {
        $town = array_keys($this->towns)[$number % count($this->towns)];

        return ['city' => $town, 'city_in_arabic' => $this->towns[$town], 'address' => "Invented building {$number}, Example Street, {$town}", 'zip' => $this->postalCode($number)];
    }

    /** An invented postal code with as many digits as the market's have, or none where there is none in use. */
    private function postalCode(int $number): ?string
    {
        return $this->postalDigits === 0 ? null : (string) (10 ** ($this->postalDigits - 1) + $number % 89999);
    }

    /** The country as an address names it: the word the platform's own lists of countries use, which for Syria is not the one people say. */
    public function countryOfAnAddress(): string
    {
        return array_column(COUNTRIES, 'name', 'code')[$this->code];
    }
}
