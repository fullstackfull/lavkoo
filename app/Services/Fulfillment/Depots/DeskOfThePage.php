<?php

namespace App\Services\Fulfillment\Depots;

use App\Models\CarrierDesk;
use App\Services\Fulfillment\AccountOfThePage;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Http\Request;

/** The carrier and the account of it a page of goods, stock or money is about. What is not there has no page. */
final readonly class DeskOfThePage
{
    private function __construct(public ProviderIdentity $carrier, public AccountOfThePage $page, public CarrierDesk $desk)
    {
    }

    public static function in(Request $request): self
    {
        $carrier = app(CarrierDesks::class)->carrier(str_replace('-', '_', (string) $request->route('carrier')));
        $page = AccountOfThePage::in($request);
        abort_if($carrier === null || $page === null, 404);

        return new self($carrier, $page, app(CarrierDesks::class)->of($carrier->code(), $page->country));
    }

    public function provider(): string
    {
        return $this->carrier->code();
    }

    public function country(): string
    {
        return $this->page->country;
    }

    /** @param array<string, mixed> $with */
    public function url(string $route, array $with = []): string
    {
        return $this->page->url('admin.fulfillment-providers.desk.' . $route, ['carrier' => $this->carrier->slug()] + $with);
    }

    /** @return array<string, mixed> what every page of the desk is given */
    public function forTheView(): array
    {
        return [
            'here' => $this, 'desk' => $this->desk, 'page' => $this->page,
            'accountChoices' => AccountOfThePage::choices(withThePlatformWideOne: !app(StaffCountryScope::class)->restricts()),
        ];
    }
}
