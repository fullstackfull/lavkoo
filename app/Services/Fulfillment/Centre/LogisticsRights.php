<?php

namespace App\Services\Fulfillment\Centre;

use App\Services\Fulfillment\ProviderSettingsForm;
use App\Services\Staff\StaffModuleAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Who may do what with the shipping companies.
 *
 * The pages that are new always ask. A page that stood before goes on with the module alone until the shop turns {@see self::SETTING} on, because a role that
 * books parcels today holds none of these keys and would stop working overnight.
 */
final class LogisticsRights
{
    public const SETTING = 'shipping_rights_apart';

    private const COSTS = 'operational_costs';

    private const PAGES = 'admin.fulfillment-providers.';

    /** What each page that stood before asks for once the rights are apart, by the name of its route. The first that fits is meant; a page that only shows is not named. */
    private const OF_THE_STANDING_PAGES = [
        'oto.parcels.returns*' => LogisticsRight::Return,
        'oto.parcels.preview' => null,
        'oto.parcels.offers' => null,
        'oto.parcels.*' => LogisticsRight::Book,
        'desk.money.*' => LogisticsRight::Cash,
        'rotate-secret' => LogisticsRight::Secrets,
        'oto.labels' => null,
        'fulfillments.label' => null,
        'oto.*' => LogisticsRight::Accounts,
        'desk.places.*' => LogisticsRight::Accounts,
        'desk.switches' => LogisticsRight::Accounts,
        'update' => LogisticsRight::Accounts,
        'test' => LogisticsRight::Accounts,
        'sync' => LogisticsRight::Accounts,
        'field-map.*' => LogisticsRight::Accounts,
        'verification.run' => LogisticsRight::Accounts,
        'torod.invoice-round-trip.*' => LogisticsRight::Accounts,
    ];

    /** The steps of one shipment share a route and are told apart by the step. Asking a carrier how a parcel stands is a reading. */
    private const OF_THE_STEPS = [
        'release' => LogisticsRight::Book, 'confirm-not-created' => LogisticsRight::Book, 'redispatch' => LogisticsRight::Book, 'link' => LogisticsRight::Book,
        'mark-delivered' => LogisticsRight::Book, 'cancel' => LogisticsRight::Cancel, 'mark-cancelled' => LogisticsRight::Cancel,
    ];

    public function __construct(private readonly StaffModuleAccess $access)
    {
    }

    public static function areApart(): bool
    {
        return (bool) getWebConfig(name: self::SETTING);
    }

    /** An account, a rule or a parcel whose country is known is judged for that country; without one the right is needed in every country of the employee. */
    public function may(LogisticsRight $right, ?string $country = null): bool
    {
        return $this->access->inCountry(admin: auth('admin')->user(), country: $country === '' ? null : $country, permissions: [$right->value]);
    }

    /** What a company costs the shop is read by whoever may open the costs of the shop, and by nobody for having the shipping pages. */
    public function mayReadCosts(?string $country = null): bool
    {
        return $this->access->inCountry(admin: auth('admin')->user(), country: $country === '' ? null : $country, permissions: [self::COSTS]);
    }

    /** Whether the signed-in person may do on a page that stood before what the button beside this question does. */
    public function mayAsBefore(LogisticsRight $right): bool
    {
        return !self::areApart() || $this->may(right: $right);
    }

    /** @return list<LogisticsRight> what this request needs on a page that stood before: nothing while the rights are not apart */
    public function neededFor(Request $request): array
    {
        $route = Str::after((string) $request->route()?->getName(), self::PAGES);
        if ($request->isMethodSafe() || !self::areApart()) {
            return [];
        }
        $right = $route === 'fulfillments.action' ? self::OF_THE_STEPS[$request->route('action')] ?? null : $this->ofThePage(route: $route);

        return array_values(array_filter([$right, $this->writesAKey($request) ? LogisticsRight::Secrets : null]));
    }

    private function ofThePage(string $route): ?LogisticsRight
    {
        foreach (self::OF_THE_STANDING_PAGES as $pages => $right) {
            if (Str::is($pages, $route)) {
                return $right;
            }
        }

        return null;
    }

    /** A form holds its empty key fields every time it is sent, so only a typed key and one that is to be forgotten count. */
    private function writesAKey(Request $request): bool
    {
        $typed = [...array_values((array) $request->input('secrets')), ...array_values($request->only(ProviderSettingsForm::secretFields()))];

        return array_filter($typed, filled(...)) !== [] || filled($request->input('forget')) || filled($request->input('clear_secrets'));
    }
}
