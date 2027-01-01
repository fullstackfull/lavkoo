<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Services\Fulfillment\Centre\NameOfACountry;
use App\Services\Fulfillment\Centre\NeedsOfAnAccount;
use App\Services\Fulfillment\Centre\PageOfAnAccount;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** What Aramex or Mylerz needs from the shop: the words of the agreement, and the places its parcels leave from with their hours. Nobody is asked anything by it. */
class NeedsController extends WhoShipsController
{
    private const MEANINGS = 60;

    public function __construct(StandingOfAccounts $standing, private readonly PageOfAnAccount $page, private readonly NeedsOfAnAccount $needs)
    {
        parent::__construct($standing);
    }

    public function show(string $carrier, int $account): View
    {
        $standing = $this->asked($carrier, $account);

        return view('admin-views.fulfillment.who-ships.needs', $this->page->head($standing) + $this->needs->of($standing->config));
    }

    public function terms(Request $request, string $carrier, int $account): RedirectResponse
    {
        abort_unless($carrier === AramexAccount::CODE, 404);
        $standing = $this->asked($carrier, $account);
        $numbers = ['service_mode' => ['nullable', 'integer', 'min:0'], 'volumetric_divisor' => ['nullable', 'numeric', 'gt:0'], 'label_report_id' => ['nullable', 'integer', 'min:1']];
        $asked = $request->validate($numbers + ['test_address' => ['nullable', 'string', 'max:250'], 'reference_prefix' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9-]+$/']]
            + array_fill_keys(Arr::flatten(NeedsOfAnAccount::TERMS), ['nullable', 'string', 'max:60'])
            + ['means' => ['nullable', 'array', 'max:' . self::MEANINGS], 'means.*.code' => ['nullable', 'string', 'max:100'], 'means.*.state' => ['nullable', Rule::in(NeedsOfAnAccount::statesOf($standing->config))]]);
        $this->mustBeTheirs($standing, (string) ($asked['test_address'] ?? ''));
        $means = collect($asked['means'] ?? [])->filter(static fn (array $row): bool => filled($row['code'] ?? null) && filled($row['state'] ?? null))
            ->mapWithKeys(static fn (array $row): array => [trim($row['code']) => $row['state']])->all();

        return $this->saving(fn () => $this->needs->writeTerms($account, Arr::except($asked, 'means'), $means));
    }

    public function place(Request $request, string $carrier, int $account, ?string $code = null): RedirectResponse
    {
        $this->asked($carrier, $account);
        $isAramex = $carrier === AramexAccount::CODE;
        $word = static fn (int $max, bool $isRequired = false): array => [$isRequired ? 'required' : 'nullable', 'string', 'max:' . $max];
        $hour = ['nullable', 'date_format:H:i', 'required_with:' . implode(',', NeedsOfAnAccount::HOURS)];
        $asked = $request->validate(['name' => $word(120, true), 'country' => ['required', Rule::in(array_keys(NameOfACountry::all()))]] + (!$isAramex ? [] : [
            'contact' => $word(100, true), 'company' => $word(100), 'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+ ()-]{6,30}$/'], 'email' => ['nullable', 'email', 'max:120'],
            'line1' => $word(200, true), 'line2' => $word(200), 'city' => $word(100, true), 'state' => $word(100), 'post_code' => $word(20),
            'ready_from' => $hour, 'collected_until' => [...$hour, 'after_or_equal:ready_from'], 'closes_at' => [...$hour, 'after_or_equal:collected_until'],
        ]));
        $switches = ['is_used' => $request->boolean('is_used')] + ($isAramex ? ['packed_by_another' => $request->boolean('packed_by_another'), 'accepts_our_waybill' => $request->boolean('accepts_our_waybill')] : []);

        return $this->saving(fn () => $this->needs->writePlace($carrier, $account, $code, $asked + $switches));
    }

    private function asked(string $carrier, int $account): StandingOfAnAccount
    {
        abort_unless(NeedsOfAnAccount::isAskedOf($carrier), 404);

        return $this->standingOf($carrier, $account);
    }

    /** Names, telephones and the keys of the account go to this address, so it is one of Aramex's own or it is none. */
    private function mustBeTheirs(StandingOfAnAccount $standing, string $address): void
    {
        if ($address !== '' && (new AramexAccount($standing->config->seenWith(['environment' => AramexAccount::TEST, 'test_address' => $address])))->address() === null) {
            throw ValidationException::withMessages(['test_address' => translate('this_is_not_a_test_address_of_aramex')]);
        }
    }
}
