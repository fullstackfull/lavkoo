<?php

namespace App\Services\Marketplace;

use App\Models\SettlementCalendar;
use App\Models\VendorSettlement;
use App\Services\Platform\Policy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which shops have their settlements drawn tonight. It draws and pays nobody: what it draws waits for a person to approve it, like any other.
 *
 * It ships off, and the nightly run then draws for every shop as it always has. While it is on, each shop has its turn on the days of the platform or on
 * days of its own, and a night on which the run did not happen is made up for by the next one.
 */
final class CalendarOfSettlements
{
    public const RULE = 'settlements_follow_a_calendar';

    public const RHYTHM = 'settlement_calendar_rhythm';

    public const WEEKDAY = 'settlement_calendar_weekday';

    public const DAY_OF_MONTH = 'settlement_calendar_day_of_month';

    public const WEEKDAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    public function __construct(private readonly Policy $policy, private readonly SettlementEngine $engine)
    {
    }

    public function isOn(): bool
    {
        return (bool) $this->policy->get(self::RULE) && Schema::hasTable('settlement_calendars');
    }

    public function daysOfThePlatform(): SettlementDays
    {
        return new SettlementDays(
            rhythm: (string) $this->policy->get(self::RHYTHM),
            weekday: (int) array_search($this->policy->get(self::WEEKDAY), self::WEEKDAYS, true) + 1,
            dayOfMonth: $this->policy->int(self::DAY_OF_MONTH),
        );
    }

    public function daysOf(?SettlementCalendar $shop): SettlementDays
    {
        return $shop?->rhythm === null ? $this->daysOfThePlatform() : new SettlementDays(
            rhythm: $shop->rhythm,
            weekday: $shop->weekday ?? 1,
            dayOfMonth: $shop->day_of_month ?? 1,
        );
    }

    public function ofShop(int $sellerId, string $sellerIs = 'seller'): ?SettlementCalendar
    {
        return SettlementCalendar::query()->where(['seller_id' => $sellerId, 'seller_is' => $sellerIs])->first();
    }

    /** Give a shop days of its own, or, without a rhythm, send it back to those of the platform. */
    public function choose(int $sellerId, ?SettlementDays $days, string $sellerIs = 'seller'): void
    {
        SettlementCalendar::query()->updateOrCreate(['seller_id' => $sellerId, 'seller_is' => $sellerIs], [
            'rhythm' => $days?->rhythm,
            'weekday' => $days?->weekday,
            'day_of_month' => $days?->dayOfMonth,
        ]);
    }

    /**
     * Draw the settlements of the shops whose turn it is.
     *
     * @return array{drawn: list<VendorSettlement>, refused: list<ABalanceCannotBeLeftUnknown>}
     */
    public function drawWhatIsDue(?CarbonImmutable $today = null): array
    {
        $today = ($today ?? CarbonImmutable::now())->startOfDay();
        $told = ['drawn' => [], 'refused' => []];
        // A shop with nothing waiting has its turn too: money that comes free the day after waits for the next one.
        $shops = SettlementCalendar::query()->get(['seller_id', 'seller_is'])->toBase()
            ->map(static fn (SettlementCalendar $shop): array => ['seller_id' => $shop->seller_id, 'seller_is' => $shop->seller_is])
            ->merge($this->engine->waiting())
            ->unique(static fn (array $shop): string => $shop['seller_is'] . '/' . $shop['seller_id']);

        foreach ($shops as $shop) {
            try {
                array_push($told['drawn'], ...$this->drawFor(sellerId: (int) $shop['seller_id'], sellerIs: $shop['seller_is'], today: $today));
            } catch (ABalanceCannotBeLeftUnknown $refusal) {
                $told['refused'][] = $refusal;
            }
        }

        return $told;
    }

    /** @return list<VendorSettlement> */
    private function drawFor(int $sellerId, string $sellerIs, CarbonImmutable $today): array
    {
        return DB::transaction(function () use ($sellerId, $sellerIs, $today): array {
            SettlementCalendar::query()->insertOrIgnore([
                'seller_id' => $sellerId, 'seller_is' => $sellerIs, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $shop = SettlementCalendar::query()->where(['seller_id' => $sellerId, 'seller_is' => $sellerIs])->lockForUpdate()->firstOrFail();
            $turn = $this->daysOf($shop)->latestUpTo($today);
            // A shop seen for the first time has missed no day before this one.
            $isDue = $turn !== null && ($shop->last_turn_on === null ? $turn->equalTo($today) : $turn->greaterThan($shop->last_turn_on));

            if ($isDue || $shop->last_turn_on === null) {
                $shop->update(['last_turn_on' => $today->toDateString()]);
            }

            return $isDue ? $this->engine->calculateEachCurrency(sellerId: $sellerId, sellerIs: $sellerIs) : [];
        });
    }
}
