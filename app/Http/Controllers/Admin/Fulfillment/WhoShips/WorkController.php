<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\OperationMode;
use App\Services\Fulfillment\Centre\PageOfAnAccount;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What an account does for the shop, and how far each of its operations may go. Only what is changed is written. */
class WorkController extends WhoShipsController
{
    public function __construct(StandingOfAccounts $standing, private readonly PageOfAnAccount $page, private readonly WhatAnAccountMayDo $may)
    {
        parent::__construct($standing);
    }

    public function show(Request $request, string $carrier, int $account): View
    {
        $standing = $this->standingOf($carrier, $account);

        return view('admin-views.fulfillment.who-ships.work', $this->page->head($standing) + $this->page->work($standing, $this->serviceIn($request, $standing)));
    }

    public function roles(Request $request, string $carrier, int $account): RedirectResponse
    {
        $standing = $this->standingOf($carrier, $account);
        $service = $this->serviceIn($request, $standing);
        $asked = $request->validate(['roles' => ['nullable', 'array'], 'roles.*' => [Rule::enum(CarrierRole::class)]])['roles'] ?? [];

        return $this->saving(fn () => DB::transaction(function () use ($standing, $service, $asked): void {
            foreach (CarrierRole::cases() as $role) {
                $isGiven = $standing->whyNotInRole($role, $service) === [];
                if ($isGiven !== in_array($role->value, $asked, true)) {
                    $this->may->giveRole(account: $standing->account, role: $role, isGiven: !$isGiven, service: $service, by: $this->by());
                }
            }
        }));
    }

    public function proveRole(Request $request, string $carrier, int $account): RedirectResponse
    {
        $standing = $this->standingOf($carrier, $account);
        $service = $this->serviceIn($request, $standing);
        $asked = $request->validate([
            'role' => ['required', Rule::enum(CarrierRole::class)],
            'is_proved' => ['required', 'boolean'],
            'proof' => ['required', 'string', 'max:500'],
            'on' => ['required', 'date', 'before_or_equal:today'],
        ]);

        return $this->saving(fn () => $this->may->proveRole(
            account: $standing->account, role: CarrierRole::from($asked['role']), isProved: (bool) $asked['is_proved'], proof: $asked['proof'], on: $asked['on'], service: $service, by: $this->by(),
        ));
    }

    public function operations(Request $request, string $carrier, int $account): RedirectResponse
    {
        $standing = $this->standingOf($carrier, $account);
        $service = $this->serviceIn($request, $standing);
        $asked = $request->validate([
            'modes' => ['required', 'array:' . implode(',', array_column(CarrierOperation::cases(), 'value'))],
            'modes.*' => [Rule::enum(OperationMode::class)],
        ])['modes'];
        $set = collect($this->page->work($standing, $service)['heaps'])->pluck('operations')->flatten(1)->mapWithKeys(static fn (array $row): array => [$row['operation']->value => $row['mode']]);

        return $this->saving(fn () => DB::transaction(function () use ($standing, $service, $asked, $set): void {
            foreach ($asked as $operation => $mode) {
                if ($set[$operation] !== OperationMode::from($mode)) {
                    $this->may->setMode(account: $standing->account, operation: CarrierOperation::from($operation), mode: OperationMode::from($mode), service: $service, by: $this->by());
                }
            }
        }));
    }
}
