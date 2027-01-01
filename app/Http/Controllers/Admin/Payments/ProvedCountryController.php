<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Http\Requests\Admin\Payments\ProvedCountryRequest;
use App\Services\Payments\Panel\CountriesOfAGateway;
use App\Services\Payments\Panel\GatewayOverview;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\PaymentPanelPermissionService as May;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\WordsOfAChange;
use App\Services\Payments\Panel\WordsOfPaying;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The countries a provider is proved to serve. They reach every market, so only who answers for all of them writes here. */
class ProvedCountryController extends PaymentPanelController
{
    public function __construct(
        SettingsDesk $desk,
        MarketsOfTheShop $markets,
        WordsOfAChange $words,
        private readonly CountriesOfAGateway $countries,
        private readonly GatewayOverview $overview,
    ) {
        parent::__construct(desk: $desk, markets: $markets, words: $words);
    }

    public function index(string $gateway): View
    {
        abort_unless(May::seesAccounts(), 403);
        $description = $this->overview->describe(key: $gateway) ?? abort(404);

        return $this->page(view: 'countries', draft: $this->desk->draft(), data: [
            'gateway' => $description,
            'known' => $this->countries->known(gateway: $description->key),
            'waiting' => $this->countries->waiting(gateway: $description->key),
            'countries' => $this->countries,
            'mayWrite' => $this->countries->isInstalled() && $this->mayWrite(),
        ]);
    }

    public function propose(ProvedCountryRequest $request): RedirectResponse
    {
        return $this->told(said: 'it_is_written_and_waits_for_another_person', do: fn () => $this->countries->propose(ability: $request->ability(), adminId: auth('admin')->id()));
    }

    public function approve(int $proposal): RedirectResponse
    {
        return $this->told(said: 'this_country_counts_as_proved_now', do: fn () => $this->countries->approve(id: $proposal, adminId: auth('admin')->id()));
    }

    public function drop(int $proposal): RedirectResponse
    {
        return $this->told(said: 'it_was_dropped_and_nothing_changed', do: fn () => $this->countries->drop(id: $proposal, adminId: auth('admin')->id()));
    }

    public function takeBack(Request $request, string $gateway): RedirectResponse
    {
        $said = $request->validate(['country' => ['required', 'string', 'size:2'], 'region' => ['nullable', 'string', 'max:32']]);
        $description = $this->overview->describe(key: $gateway) ?? abort(404);

        return $this->told(said: 'this_country_is_closed_now', do: fn () => $this->countries->takeBack(
            gateway: $description->key, country: $said['country'], region: $said['region'] ?? null, adminId: auth('admin')->id(),
        ));
    }

    /** @param callable(): void $do */
    private function told(string $said, callable $do): RedirectResponse
    {
        abort_unless($this->mayWrite(), 403);
        try {
            $do();
            ToastMagic::success(WordsOfPaying::named($said));
        } catch (DomainException $refused) {
            ToastMagic::error(WordsOfPaying::named($refused->getMessage()));

            return back()->withInput();
        }

        return back();
    }

    private function mayWrite(): bool
    {
        return May::canIn(permission: May::APPROVE_LINKS, markets: null);
    }
}
