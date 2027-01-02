<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Enums\GlobalConstant;
use App\Services\Fulfillment\Centre\PageOfAnAccount;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Where an account may ship: what the terms say, what was proved on it and what the owner chose, never mixed up, and cash at the door by itself. */
class RoadsController extends WhoShipsController
{
    private const ANSWERS = ['yes' => true, 'no' => false, 'unknown' => null];

    public function __construct(StandingOfAccounts $standing, private readonly PageOfAnAccount $page, private readonly WhatAnAccountMayDo $may)
    {
        parent::__construct($standing);
    }

    public function show(Request $request, string $carrier, int $account): View
    {
        $standing = $this->standingOf($carrier, $account);

        return view('admin-views.fulfillment.who-ships.roads', $this->page->head($standing) + $this->page->roads($standing, $this->serviceIn($request, $standing)) + ['countries' => array_column(GlobalConstant::COUNTRIES, 'code')]);
    }

    public function write(Request $request, string $carrier, int $account): RedirectResponse
    {
        $standing = $this->standingOf($carrier, $account);
        $service = $this->serviceIn($request, $standing);
        $answer = ['required', Rule::in(array_keys(self::ANSWERS))];
        $asked = $request->validate([
            'from' => ['required', 'string', 'size:2', 'alpha'],
            'to' => ['required', 'string', 'size:2', 'alpha'],
            'terms_say' => $answer,
            'terms_source' => ['nullable', 'required_unless:terms_say,unknown', 'string', 'max:500'],
            'terms_version' => ['nullable', 'string', 'max:60'],
            'terms_read_on' => ['nullable', 'date', 'before_or_equal:today'],
            'is_proved' => $answer,
            'proof' => ['nullable', 'required_unless:is_proved,unknown', 'string', 'max:500'],
            'proved_on' => ['nullable', 'date', 'before_or_equal:today'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'cash_terms_say' => $answer,
            'cash_is_proved' => $answer,
            'cash_proof' => ['nullable', 'required_unless:cash_is_proved,unknown', 'string', 'max:500'],
            'cash_currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'most_cash' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);
        foreach (['terms_say', 'is_proved', 'cash_terms_say', 'cash_is_proved'] as $fact) {
            $asked[$fact] = self::ANSWERS[$asked[$fact]];
        }
        $asked['cash_currency'] = isset($asked['cash_currency']) ? strtoupper($asked['cash_currency']) : null;

        return $this->saving(fn () => $this->may->writeRoad(
            account: $standing->account, from: $asked['from'], to: $asked['to'], facts: array_diff_key($asked, ['from' => 1, 'to' => 1]) + ['proved_by' => $asked['is_proved'] === null ? null : $this->by()], service: $service,
        ));
    }

    public function choose(Request $request, string $carrier, int $account): RedirectResponse
    {
        $standing = $this->standingOf($carrier, $account);
        $service = $this->serviceIn($request, $standing);
        $asked = $request->validate([
            'from' => ['required', 'string', 'size:2', 'alpha'],
            'to' => ['required', 'string', 'size:2', 'alpha'],
            'what' => ['required', Rule::in(['road', 'cash'])],
            'is_open' => ['required', 'boolean'],
        ]);
        $with = ['account' => $standing->account, 'from' => $asked['from'], 'to' => $asked['to'], 'isOpen' => (bool) $asked['is_open'], 'service' => $service, 'by' => $this->by()];

        return $this->saving(fn () => $asked['what'] === 'cash' ? $this->may->chooseCash(...$with) : $this->may->chooseRoad(...$with));
    }
}
