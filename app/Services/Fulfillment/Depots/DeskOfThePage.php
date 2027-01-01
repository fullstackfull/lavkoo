<?php

namespace App\Services\Fulfillment\Depots;

use App\Models\CarrierDesk;
use App\Services\Fulfillment\AccountOfThePage;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\ProductCountry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/** The carrier and the account of it a page of goods, stock or money is about. What is not there has no page. */
final readonly class DeskOfThePage
{
    private function __construct(public ProviderIdentity $carrier, private string $accountKey, private ProviderConfig $account, public CarrierDesk $desk)
    {
    }

    public static function in(Request $request): self
    {
        return self::named($request) ?? abort(404);
    }

    /** The country of the account a request names: '' for one of no country in particular, null where there is no such account. */
    public static function countryNamedBy(Request $request): ?string
    {
        return self::named($request)?->account->country;
    }

    public function provider(): string
    {
        return $this->carrier->code();
    }

    public function accountKey(): string
    {
        return $this->accountKey;
    }

    /** @param array<string, mixed> $with */
    public function url(string $route, array $with = []): string
    {
        return $this->urlUnder($this->accountKey, $route, $with);
    }

    /** The account this desk belongs to, where the carrier has pages of its own for its accounts. */
    public function back(): string
    {
        $ownPage = 'admin.fulfillment-providers.' . $this->carrier->slug() . '.show';

        return ctype_digit($this->accountKey) && Route::has($ownPage) ? route($ownPage, $this->accountKey) : route('admin.fulfillment-providers.index');
    }

    /** @return list<array{name: string, country: string, href: string, is_open: bool}> the accounts the signed-in person may choose between, each with this same page of it */
    public function choices(string $route): array
    {
        $scope = app(StaffCountryScope::class);
        $choices = [];
        foreach (app(CarrierDesks::class)->accountsOf($this->carrier) as $key => $account) {
            if (!$scope->restricts() || ($account->country !== '' && $scope->allows($account->country))) {
                $choices[] = ['name' => self::nameOf($account, (string) $key), 'country' => $account->country, 'href' => $this->urlUnder((string) $key, $route), 'is_open' => (string) $key === $this->accountKey];
            }
        }

        return $choices;
    }

    private static function named(Request $request): ?self
    {
        $desks = app(CarrierDesks::class);
        $carrier = $desks->carrier(str_replace('-', '_', (string) $request->route('carrier')));
        if ($carrier === null) {
            return null;
        }
        $accounts = $desks->accountsOf($carrier);
        $asked = $request->input(AccountOfThePage::FIELD);
        // Where no account is the platform-wide one, a page that names none opens with the first.
        $key = is_scalar($asked) ? (string) $asked : (string) (array_key_exists('', $accounts) ? '' : array_key_first($accounts));

        return isset($accounts[$key]) ? new self($carrier, $key, $accounts[$key], $desks->of($carrier->code(), $key)) : null;
    }

    private static function nameOf(ProviderConfig $account, string $key): string
    {
        $country = $account->country === '' ? translate('all_markets_platform_default') : ProductCountry::label(country: $account->country);
        $name = $account->string('name');

        return $key === $account->country ? $country : trim(($name !== '' ? $name : '#' . $key) . ' · ' . $country);
    }

    /** @param array<string, mixed> $with */
    private function urlUnder(string $accountKey, string $route, array $with = []): string
    {
        return route('admin.fulfillment-providers.desk.' . $route, ['carrier' => $this->carrier->slug()] + $with + ($accountKey === '' ? [] : [AccountOfThePage::FIELD => $accountKey]));
    }
}
