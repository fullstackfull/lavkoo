<?php

namespace App\Services\Catalog\Works;

use App\Models\Admin;
use App\Models\ProductWork;
use App\Models\ProductWorkLine;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The employee a work on many products is done for, as their account, their role and their countries stand now. A work goes on long after the page it was
 * asked on, so they are read again before every portion. The work of a shop has no employee behind it.
 */
final class AskerOfAWork
{
    public const HAS_NO_ACCOUNT = 'the_employee_who_asked_for_this_has_no_open_account_any_more';

    public const MAY_NOT = 'the_employee_who_asked_for_this_may_not_change_products_any_more';

    public const OTHER_COUNTRY = 'the_employee_who_asked_for_this_does_not_work_with_the_country_of_this_product_now';

    /** Among the settings of a work: who said last that it is to be done or taken back. */
    public const PRESSED_BY = 'pressed_by';

    private const MODULE = 'catalog';

    /** The administrator every closed door stays open for, as at the sign-in. */
    private const FIRST_ADMINISTRATOR = 1;

    public function __construct(private readonly StaffCountryScope $countries, private readonly StaffModuleAccess $access)
    {
    }

    public function of(ProductWork $work): ?Admin
    {
        return $work->admin_id === null ? null : Admin::query()->with('role')->find($work->settings[self::PRESSED_BY] ?? $work->admin_id);
    }

    /** Why nothing more of the work is done, or null while it goes on. */
    public function whyItStops(ProductWork $work, ?Admin $asker): ?string
    {
        return match (true) {
            $work->admin_id === null => null,
            $asker === null, $asker->id !== self::FIRST_ADMINISTRATOR && (int) $asker->status !== 1 => self::HAS_NO_ACCOUNT,
            !$this->access->ownRoleAllows(admin: $asker, permissions: [self::MODULE]) => self::MAY_NOT,
            default => null,
        };
    }

    /**
     * @param Collection<int, ProductWorkLine> $lines
     * @return list<int> those of a country the employee does not hold now; a product that is gone is left to the work itself
     */
    public function linesOfOtherCountries(ProductWork $work, ?Admin $asker, Collection $lines): array
    {
        $held = $this->countries->countriesFor(admin: $asker, modules: [[self::MODULE]]);
        if ($held === null) {
            return [];
        }

        $countries = DB::table('products')->whereIn('id', $lines->pluck('product_id')->filter())->pluck(StorefrontCatalog::COLUMN, 'id');
        // A new product that names no country is kept in the one the column falls back to.
        $ofANewOne = $work->settings['country'] ?? HomeCountry::code();

        return $lines->filter(static fn (ProductWorkLine $line): bool => match (true) {
            $line->product_id === null => !in_array($ofANewOne, $held, true),
            default => $countries->has($line->product_id) && !in_array($countries[$line->product_id], $held, true),
        })->modelKeys();
    }
}
