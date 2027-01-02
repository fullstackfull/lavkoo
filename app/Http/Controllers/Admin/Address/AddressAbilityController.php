<?php

namespace App\Http\Controllers\Admin\Address;

use App\Enums\Address\AddressAbility;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Address\AddressAbilityRequest;
use App\Http\Requests\Admin\Address\MissingPlaceDecisionRequest;
use App\Models\AddressPlaceProposal;
use App\Services\Address\AddressSchema;
use App\Services\Geography\Address\AddressAbilities;
use App\Services\Geography\Address\ProposedPlaces;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What the address can do beyond what it always did, each with a switch of its own, and the places customers said are missing. */
class AddressAbilityController extends Controller
{
    public function __construct(private readonly AddressAbilities $abilities, private readonly ProposedPlaces $proposals)
    {
    }

    public function index(Request $request): View
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(AddressPlaceProposal::STATUSES)]]);
        $status = $filters['status'] ?? AddressPlaceProposal::WAITING;

        return view('admin-views.address.abilities', [
            'abilities' => AddressAbility::cases(),
            'formMayBeOn' => AddressSchema::enabled(),
            'status' => $status,
            'counts' => $this->proposals->counts(),
            'proposals' => $this->proposals->listed($status),
        ]);
    }

    public function update(AddressAbilityRequest $request): RedirectResponse
    {
        foreach (AddressAbility::cases() as $ability) {
            $this->abilities->switch(ability: $ability, on: (int) $request->validated($ability->value) === 1);
        }
        ToastMagic::success(translate('address_abilities_saved'));

        return redirect()->route('admin.address-system.abilities.index');
    }

    public function decide(MissingPlaceDecisionRequest $request, int $proposal): RedirectResponse
    {
        $this->proposals->decide(proposalId: $proposal, status: $request->validated('status'), adminId: (int) auth('admin')->id());
        ToastMagic::success(translate('address_missing_place_decided'));

        return back();
    }
}
