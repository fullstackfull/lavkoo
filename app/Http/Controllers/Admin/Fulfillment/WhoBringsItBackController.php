<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Enums\Fulfillment\StepOfAParcel;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\ManualChoice;
use App\Services\Fulfillment\OwnGoods\StepsOfAParcel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** A person names who brings goods of one parcel back, or exchanges them, and says why. It is kept and nobody is asked. */
class WhoBringsItBackController extends CarrierDeskController
{
    public function __construct()
    {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function choose(Request $request, StepsOfAParcel $steps, int $id): RedirectResponse
    {
        $parcel = ProviderFulfillment::findOrFail($id);
        $said = $request->validate([
            'kind' => ['required', Rule::in([StepOfAParcel::BringBack->value, StepOfAParcel::Exchange->value])], 'company' => ['nullable', 'string', 'max:120'],
            'why' => ['nullable', 'required_with:company', 'string', 'max:500'],
        ]);
        $choice = filled($said['company'] ?? null) ? self::choiceOf($said['company']) : null;

        return $this->done(static function () use ($steps, $parcel, $said, $choice): string {
            $steps->chooseWhoGoes(parcel: $parcel, kind: StepOfAParcel::from($said['kind']), choice: $choice, why: (string) ($said['why'] ?? ''));

            return translate('it_is_written_down');
        }, typed: $said);
    }

    private static function choiceOf(string $company): ManualChoice
    {
        [$key, $service] = array_pad(explode('|', $company, 2), 2, '');
        $account = AccountOfACompany::ofKey($key);
        abort_if($account === null, 422);

        return new ManualChoice(account: $account, service: $service === '' ? null : $service, by: auth('admin')->id(), roleOfWhoChose: auth('admin')->user()?->admin_role_id);
    }
}
