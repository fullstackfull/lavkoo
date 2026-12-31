<?php

namespace App\Services\Wholesale;

use App\Models\WholesaleGroup;
use App\Models\WholesaleMember;
use App\Services\Catalogue\PostedProductFigures;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Storefront\StorefrontResolver;
use Closure;
use Illuminate\Support\Facades\DB;

/** The groups themselves: what they are called, where they buy, what is taken off and how much they have to order. */
final readonly class WholesaleGroups
{
    private const TABLE = 'wholesale_groups';

    public function __construct(private StaffCountryScope $staff, private StorefrontMarketRows $markets)
    {
    }

    /** @return list<string> the countries a group can be made for, and none where the shop sells in one place */
    public function countriesToChoose(): array
    {
        $storefronts = StorefrontResolver::fromConfig();

        return $storefronts->isEnabled() ? $this->staff->narrow(countries: $storefronts->configuredCountries()) : [];
    }

    /**
     * @param array{name: string, storefront_country?: ?string, is_active?: bool, percent?: float|string|null, minimum_order?: float|string|null, note?: ?string} $typed the smallest order
     *                                                                                                                                                    in the money of the country
     */
    public function save(array $typed, ?WholesaleGroup $group = null): WholesaleGroup
    {
        $group ??= new WholesaleGroup();
        $choices = $this->countriesToChoose();
        // The prices of a group are in the money of its country, so it keeps the country it was made for.
        $country = $group->exists ? $group->storefront_country : ($typed['storefront_country'] ?? null);
        if (!$group->exists && $choices !== [] && !in_array($country, $choices, true)) {
            throw WholesaleRefusedException::because('choose_the_country_of_the_group');
        }

        $group->fill([
            'name' => trim($typed['name']),
            'storefront_country' => $group->exists ? $country : $this->markets->stampFor(table: self::TABLE, country: $country),
            'is_active' => (bool) ($typed['is_active'] ?? false),
            'percent' => round((float) ($typed['percent'] ?? 0), 2),
            'note' => trim((string) ($typed['note'] ?? '')) ?: null,
        ]);
        $group->minimum_order = $this->inItsMoney(group: $group, work: static fn (): float => (float) PostedProductFigures::asStored(converted: currencyConverter(amount: (float) ($typed['minimum_order'] ?? 0))));
        $group->save();

        return $group;
    }

    /** Somebody who buys in a group is never left without one by its deletion: they are moved first. What was sold keeps its name. */
    public function delete(WholesaleGroup $group): void
    {
        DB::transaction(static function () use ($group): void {
            WholesaleGroup::query()->lockForUpdate()->findOrFail($group->id);
            if (WholesaleMember::query()->where('group_id', $group->id)->exists()) {
                throw WholesaleRefusedException::because('somebody_buys_in_this_group_move_them_first_or_switch_it_off');
            }
            $group->prices()->withoutGlobalScopes()->delete();
            $group->delete();
        });
    }

    public function inItsMoney(WholesaleGroup $group, Closure $work): mixed
    {
        return withinTheMarketOf(market: $group->storefront_country, callback: $work);
    }

    /** The smallest order as somebody types it. */
    public function smallestOrderTyped(WholesaleGroup $group): float
    {
        return $this->inItsMoney(group: $group, work: static fn (): float => (float) usdToDefaultCurrencyForEditing(amount: $group->minimum_order));
    }

    public function smallestOrderInWords(WholesaleGroup $group): string
    {
        return $this->inItsMoney(group: $group, work: static fn (): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $group->minimum_order), currencyCode: getCurrencyCode()));
    }

    /** Whether the goods of this country are sold to the group. */
    public static function buysIn(WholesaleGroup $group, ?string $country): bool
    {
        return !ProductCountry::isTracked() || ($group->storefront_country ?? ProductCountry::defaultCountry()) === ($country ?? ProductCountry::defaultCountry());
    }
}
