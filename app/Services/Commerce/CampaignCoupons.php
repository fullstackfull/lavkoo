<?php

namespace App\Services\Commerce;

use App\Models\Coupon;
use App\Models\ExperienceCampaign;
use App\Services\AuditLogger;
use App\Services\Coupon\CouponSwitches;
use App\Services\Coupon\CouponsByTheirDays;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontVisibility;
use App\Services\Theme\ThemePermissionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The coupons of a campaign (i:357, GCC-17: central campaigns, local coupon rules).
 *
 * A campaign owns no money. For each market it runs in it names coupons of that market, and the amounts, the currency, the limits, the items
 * and the budget are the coupon's own, typed on the coupon screens under their permission and borne by the coupon's own bearer. There is no
 * figure of a whole campaign, which would add six currencies into one.
 *
 * What the link does is one thing: a coupon that a campaign names redeems only while such a campaign is live in the market the customer buys
 * in. It is asked in {@see Coupon::scopeForStorefront()}, through which every list and every redemption of the website and the customer app
 * finds its coupons, and by {@see mayRedeem()} at the three tills. The limits of `gcc.coupons.limits` are a separate question.
 *
 * While they are off ({@see CouponSwitches}), as it ships, no link is read or written.
 */
final class CampaignCoupons
{
    public const SETTING = 'gcc.campaigns.coupons.enabled';

    public const TABLE = 'experience_campaign_coupons';

    /** The permission of the coupon screens, which linking a coupon needs beside the campaign's own. */
    private const PERMISSION_OF_THE_COUPON_SCREENS = 'marketing';

    private static ?bool $tableReady = null;

    public function __construct(
        private readonly StaffCountryScope $scope,
        private readonly StaffModuleAccess $access,
        private readonly ThemePermissionService $permissions,
        private readonly AuditLogger $audit,
    ) {
    }

    public static function isOn(): bool
    {
        return CouponSwitches::isOn(CouponSwitches::OF_CAMPAIGNS) && self::tableReady();
    }

    /** Keeps the coupons no campaign names, and those of a campaign that is live in this store. */
    public static function narrow(Builder $coupons, ?string $store = null): Builder
    {
        if (!self::isOn()) {
            return $coupons;
        }

        $couponId = $coupons->qualifyColumn('id');
        $liveCampaigns = self::campaignsLiveIn(store: $store ?? StorefrontCatalog::storefront() ?? StorefrontResolver::fromConfig()->defaultCountry());

        return $coupons->where(static fn (Builder $redeemable): Builder => $redeemable
            ->whereNotIn($couponId, DB::table(self::TABLE)->select('coupon_id'))
            ->orWhereIn($couponId, DB::table(self::TABLE)->whereIn('experience_campaign_id', $liveCampaigns)->select('coupon_id')));
    }

    /**
     * The same question about one coupon, for a till, which is served from no storefront.
     *
     * @param string|null $soldIn the store of the goods, for a coupon that belongs to no store of its own
     */
    public static function mayRedeem(int|string $couponId, ?string $soldIn = null): bool
    {
        return !self::isOn() || self::narrow(
            coupons: Coupon::withoutGlobalScopes()->whereKey($couponId),
            store: CouponCountry::storeOf(couponId: $couponId) ?? $soldIn,
        )->exists();
    }

    /** Whether the signed-in employee may link the coupons of some market at all. */
    public function mayLink(): bool
    {
        return self::isOn() && $this->marketsOfTheEmployee() !== [];
    }

    /**
     * The coupons an employee may give this campaign or take from it: of the markets they work in, those the campaign may offer in a market it
     * runs in, and those it names already.
     *
     * @return Collection<int, Coupon>
     */
    public function offeredFor(ExperienceCampaign $campaign): Collection
    {
        $markets = $this->marketsOfTheEmployee();
        $linked = $this->idsOf(campaign: $campaign);
        $runsIn = $this->marketsOf(campaign: $campaign);

        return Coupon::query()->where('added_by', 'admin')
            ->where(static fn (Builder $kept): Builder => CouponsByTheirDays::notOver($kept)->orWhereIn('id', $linked))
            ->orderByDesc('id')->get()
            ->filter(static fn (Coupon $coupon): bool => in_array(self::marketOf(coupon: $coupon), $markets, true)
                && (in_array($coupon->id, $linked, true) || !CouponCountry::isTracked() || in_array(self::marketOf(coupon: $coupon), $runsIn, true)))
            ->values();
    }

    /** The market whose money a coupon is typed in: a coupon that names none is the default store's. */
    public static function marketOf(Coupon $coupon): string
    {
        return $coupon->storefront_country ?: StorefrontResolver::fromConfig()->defaultCountry();
    }

    /** @return list<string> the markets the campaign runs in, which is every one for a campaign that names none */
    public function marketsOf(ExperienceCampaign $campaign): array
    {
        return StorefrontVisibility::reachOf(entityType: StorefrontVisibility::EXPERIENCE_CAMPAIGN, entityId: $campaign->id);
    }

    /** @return list<int> */
    public function idsOf(ExperienceCampaign $campaign): array
    {
        return DB::table(self::TABLE)->where('experience_campaign_id', $campaign->id)->pluck('coupon_id')
            ->map(static fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * How many coupons each of these campaigns names, counted in the markets whose coupons the employee works with.
     *
     * @param Collection<int, ExperienceCampaign> $campaigns
     * @return array<int, int> the number of the campaign, and of its coupons; one that names none is left out
     */
    public function countOfEach(Collection $campaigns): array
    {
        if (!self::isOn()) {
            return [];
        }

        $markets = $this->marketsOfTheEmployee();
        $named = DB::table(self::TABLE)->whereIn('experience_campaign_id', $campaigns->modelKeys())->get(['experience_campaign_id', 'coupon_id']);
        $theirs = Coupon::query()->whereKey($named->pluck('coupon_id')->unique()->all())->get()
            ->filter(static fn (Coupon $coupon): bool => in_array(self::marketOf(coupon: $coupon), $markets, true))->modelKeys();

        return $named->whereIn('coupon_id', $theirs)->countBy('experience_campaign_id')->all();
    }

    /**
     * Whether each of these coupons waits for a campaign: true for one whose campaigns are all over, paused or deleted.
     *
     * @param Collection<int, Coupon> $coupons
     * @return list<int>
     */
    public function waitingAmong(Collection $coupons): array
    {
        return $coupons->reject(static fn (Coupon $coupon): bool => self::mayRedeem(couponId: $coupon->id))->pluck('id')->values()->all();
    }

    /**
     * Replaces the coupons of the campaign among those the employee may touch, and leaves the others where they are: the links of a market
     * that is not theirs are neither shown to them nor dropped when they save.
     *
     * @param list<int|string> $chosen
     */
    public function replace(ExperienceCampaign $campaign, array $chosen): void
    {
        DB::transaction(function () use ($campaign, $chosen): void {
            ExperienceCampaign::withoutGlobalScopes()->whereKey($campaign->id)->lockForUpdate()->first();
            $offered = $this->offeredFor(campaign: $campaign);
            $before = $this->idsOf(campaign: $campaign);
            $wanted = $offered->pluck('id')->intersect(array_map('intval', $chosen))->values()->all();
            $added = array_values(array_diff($wanted, $before));
            $removed = array_values(array_diff(array_intersect($before, $offered->pluck('id')->all()), $wanted));

            DB::table(self::TABLE)->where('experience_campaign_id', $campaign->id)->whereIn('coupon_id', $removed)->delete();
            DB::table(self::TABLE)->whereNull('experience_campaign_id')->whereIn('coupon_id', $added)->delete();
            DB::table(self::TABLE)->insert(array_map(static fn (int $couponId): array => [
                'experience_campaign_id' => $campaign->id, 'coupon_id' => $couponId, 'created_at' => now(), 'updated_at' => now(),
            ], $added));

            $this->recordTheChange(campaign: $campaign, offered: $offered, before: $before, added: $added, removed: $removed);
        });
    }

    /** The coupons of a campaign that is being deleted stay closed: without a row they would redeem outside any campaign. */
    public function closeThoseOf(ExperienceCampaign $campaign): void
    {
        if (self::tableReady()) {
            DB::table(self::TABLE)->where('experience_campaign_id', $campaign->id)->update(['experience_campaign_id' => null, 'updated_at' => now()]);
        }
    }

    /** The lists of coupons that are kept in a cache, which have to be read again once a campaign, or what it names, has changed. */
    public static function forgetTheCachedLists(): void
    {
        if (self::isOn()) {
            cacheRemoveByType(type: 'shops');
        }
    }

    /** Forgets what was learnt about the schema, for a test that builds its own tables. */
    public static function forget(): void
    {
        self::$tableReady = null;
    }

    /**
     * One line for each market whose coupons moved, so the reader of one market's log is told of its own.
     *
     * @param Collection<int, Coupon> $offered
     * @param list<int> $before
     * @param list<int> $added
     * @param list<int> $removed
     */
    private function recordTheChange(ExperienceCampaign $campaign, Collection $offered, array $before, array $added, array $removed): void
    {
        foreach ($offered->groupBy(static fn (Coupon $coupon): string => self::marketOf(coupon: $coupon)) as $market => $coupons) {
            $had = $coupons->whereIn('id', $before);

            if ($coupons->whereIn('id', [...$added, ...$removed])->isEmpty()) {
                continue;
            }

            $this->audit->record(
                action: 'commerce.campaign_coupons_changed',
                subject: $campaign,
                before: ['coupons' => $had->pluck('code')->values()->all()],
                after: ['coupons' => $coupons->whereIn('id', [...$had->whereNotIn('id', $removed)->pluck('id'), ...$added])->pluck('code')->values()->all()],
                country: (string) $market,
            );
        }
    }

    /**
     * The markets where the employee may do both things linking is: work on the campaign, and on the coupons.
     *
     * @return list<string>
     */
    private function marketsOfTheEmployee(): array
    {
        $admin = auth('admin')->user();
        $markets = $this->scope->countriesOf(admin: $admin) ?? StorefrontResolver::fromConfig()->configuredCountries();

        return array_values(array_filter($markets, fn (string $market): bool => $this->permissions->canEdit(countries: [$market])
            && $this->access->inCountry(admin: $admin, country: $market, permissions: [self::PERMISSION_OF_THE_COUPON_SCREENS])));
    }

    /** @return list<int> */
    private static function campaignsLiveIn(string $store): array
    {
        return ExperienceCampaign::withoutGlobalScopes()->whereIn('status', ExperienceCampaign::SERVABLE_STATUSES)->get()
            ->filter(static fn (ExperienceCampaign $campaign): bool => $campaign->isLive()
                && StorefrontVisibility::isVisible(entityType: StorefrontVisibility::EXPERIENCE_CAMPAIGN, entityId: $campaign->id, country: $store))
            ->pluck('id')->values()->all();
    }

    private static function tableReady(): bool
    {
        return self::$tableReady ??= Schema::hasTable(self::TABLE) && Schema::hasTable('experience_campaigns');
    }
}
