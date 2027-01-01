<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Enums\Fulfillment\ProviderCode;
use App\Services\Fulfillment\Centre\AccountCheck;
use App\Services\Fulfillment\Centre\PageOfAnAccount;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Storefront\ProductCountry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The card of one account: what it is, its keys, what was proved and what is missing. Saving and looking are two things, and neither makes anything outside. */
class AccountController extends WhoShipsController
{
    public function __construct(StandingOfAccounts $standing, private readonly PageOfAnAccount $page)
    {
        parent::__construct($standing);
    }

    public function show(string $carrier, int $account): View|RedirectResponse
    {
        $standing = $this->standingOf($carrier, $account);
        if ($standing->stoodBefore) {
            return redirect()->to(self::pageItAlwaysHad($standing));
        }

        return view('admin-views.fulfillment.who-ships.account', $this->page->head($standing) + $this->page->card($standing));
    }

    public function update(Request $request, string $carrier, int $account): RedirectResponse
    {
        $this->newAccount($carrier, $account);
        $asked = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'storefront_country' => ['nullable', Rule::in(ProductCountry::offered())],
            'legal_entity_id' => ['nullable', 'integer', 'exists:legal_entities,id'],
            'merchant_number' => ['nullable', 'string', 'max:100'],
            'contract_number' => ['nullable', 'string', 'max:100'],
            'contract_version' => ['nullable', 'string', 'max:40'],
            'contract_from' => ['nullable', 'date'],
            'contract_until' => ['nullable', 'date', 'after_or_equal:contract_from'],
            'plan' => ['nullable', 'string', 'max:120'],
            'catalogue_currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'parcel_currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'cash_currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'settlement_currency' => ['nullable', 'string', 'size:3', 'alpha'],
        ]);
        foreach (['catalogue_currency', 'parcel_currency', 'cash_currency', 'settlement_currency'] as $currency) {
            $asked[$currency] = isset($asked[$currency]) ? strtoupper($asked[$currency]) : null;
        }

        return $this->saving(static fn () => CarrierAccountBook::of($carrier)->save(id: $account, facts: $asked));
    }

    public function keys(Request $request, string $carrier, int $account): RedirectResponse
    {
        $names = array_keys($this->page->keys($this->newAccount($carrier, $account)));
        // Named `secrets[...]`, which a refused form never copies into the session (bootstrap/app.php).
        $asked = $request->validate([
            'secrets' => ['nullable', 'array:' . implode(',', $names)],
            'secrets.*' => ['nullable', 'string', 'max:4000'],
            'forget' => ['nullable', 'array'],
            'forget.*' => [Rule::in($names)],
        ]);

        return $this->saving(static fn () => CarrierAccountBook::of($carrier)->save(id: $account, secrets: $asked['secrets'] ?? [], forget: array_values($asked['forget'] ?? [])));
    }

    public function contract(Request $request, string $carrier, int $account): RedirectResponse
    {
        $this->newAccount($carrier, $account);
        $proof = $request->validate(['proof' => ['required', 'string', 'max:500']])['proof'];

        return $this->saving(fn () => CarrierAccountBook::of($carrier)->proveContract(id: $account, proof: $proof, by: $this->by()));
    }

    public function turn(Request $request, string $carrier, int $account): RedirectResponse
    {
        $this->newAccount($carrier, $account);
        $isOn = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];

        return $this->saving(static fn () => CarrierAccountBook::of($carrier)->save(id: $account, enabled: $isOn));
    }

    public function check(string $carrier, int $account, AccountCheck $check): RedirectResponse
    {
        $result = $check->look($this->newAccount($carrier, $account));
        $result->ok ? SafeToast::success($result->message) : SafeToast::warning('', $result->message);

        return back();
    }

    public function stop(Request $request, string $carrier, int $account): RedirectResponse
    {
        $this->newAccount($carrier, $account);
        $because = $request->validate(['because' => ['required', 'string', 'max:250']])['because'];

        return $this->saving(fn () => CarrierAccountBook::of($carrier)->stop(id: $account, because: $because, by: $this->by()));
    }

    public function goOn(string $carrier, int $account): RedirectResponse
    {
        $this->newAccount($carrier, $account);

        return $this->saving(static fn () => CarrierAccountBook::of($carrier)->goOn(id: $account));
    }

    /** The page an account that stood before is set up on. */
    public static function pageItAlwaysHad(StandingOfAnAccount $standing): string
    {
        $carrier = ProviderCode::tryFrom($standing->account->provider);

        return $carrier === null
            ? route('admin.fulfillment-providers.oto.show', $standing->account->id)
            : route('admin.fulfillment-providers.show', array_filter([$carrier->slug(), 'account' => $standing->config?->country]));
    }

    /** The keys and the card of an account that stood before are changed on its own page only. */
    private function newAccount(string $carrier, int $account): StandingOfAnAccount
    {
        $standing = $this->standingOf($carrier, $account);
        abort_if($standing->stoodBefore, 404);

        return $standing;
    }
}
