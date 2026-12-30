<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

use App\Services\Localization\LanguageOfAFolder;
use Carbon\CarbonImmutable;

/** One market while it is being built: what it is like, how large it is, and who and what the steps before have put in it. */
final class MarketStage
{
    /** Warehouses a market has: the platform's own and one of each of its first shops. */
    public const WAREHOUSES = 5;

    /** @var list<array{id: int, shop: int, commission: float}> */
    public array $sellers = [];

    /** @var list<array{id: int, address: int, name: string, phone: string, mail: string, place: array{city: string, city_in_arabic: string, address: string, zip: string}, since: CarbonImmutable}> */
    public array $customers = [];

    /** @var list<ProductOnSale> */
    public array $products = [];

    /** @var list<array{id: int, code: string, kind: string, percent: float, amount: int, least: int, most: int, seller: ?int, from: CarbonImmutable, until: CarbonImmutable, open: bool}> */
    public array $coupons = [];

    /** @var list<int> */
    public array $couriers = [];

    /** @var array<int, int> the ways the market sends, the price in smallest units by the id of the method */
    public array $sendingCosts = [];

    public function __construct(
        public readonly MarketProfile $market,
        public readonly WorldSize $size,
        public readonly int $seed,
        public readonly Rows $rows,
        public readonly CarbonImmutable $now,
        public readonly int $company,
        public readonly string $companyName,
        public readonly string $companyOnPaper,
        public readonly ?int $warehouse,
        public readonly string $passwordHash,
    ) {
    }

    public function dice(string $subject): Dice
    {
        return new Dice(seed: $this->seed, subject: "{$this->market->code}/{$subject}");
    }

    public function mail(string $who): string
    {
        return PlatformWorld::mailOf($who . '.' . strtolower($this->market->code));
    }

    /** A number for a person of this market that nobody else of the world has. */
    public function mobile(int $line): string
    {
        return $this->market->mobile($line);
    }

    /** A moment some days ago, between nine in the morning and eleven at night. */
    public function daysAgo(int $days, Dice $dice): CarbonImmutable
    {
        return $this->now->subDays($days)->setTime($dice->between(9, 22), $dice->between(0, 59), $dice->between(0, 59));
    }

    /** @return array{created_at: string, updated_at: string} */
    public static function at(CarbonImmutable $moment, ?CarbonImmutable $changed = null): array
    {
        return ['created_at' => $moment->toDateTimeString(), 'updated_at' => ($changed ?? $moment)->toDateTimeString()];
    }

    /** @param array<string, string> $words */
    public function inArabic(string $type, int $id, array $words): void
    {
        foreach ($words as $key => $value) {
            $this->rows->add('translations', ['translationable_type' => $type, 'translationable_id' => $id, 'locale' => LanguageOfAFolder::ofTheShopsArabic(), 'key' => $key, 'value' => $value]);
        }
    }
}
