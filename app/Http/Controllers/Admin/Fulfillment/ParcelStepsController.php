<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Enums\Fulfillment\ConditionOfReturnedGoods;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\CarrierParcelStep;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\OwnGoods\GoodsComingBack;
use App\Services\Fulfillment\OwnGoods\StepsOfAParcel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** What comes after the booking of a parcel: its pickup, a return, an exchange, and the look at what came back. Each is asked once. */
class ParcelStepsController extends CarrierDeskController
{
    public function __construct(private readonly StepsOfAParcel $steps, private readonly GoodsComingBack $goods)
    {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function ask(Request $request, int $id): RedirectResponse
    {
        $parcel = ProviderFulfillment::findOrFail($id);
        $said = $request->validate([
            'kind' => ['required', Rule::enum(StepOfAParcel::class)], 'form' => ['required', 'uuid'], 'number_there' => ['nullable', 'string', 'max:120'], 'wanted_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500'], 'units' => ['nullable', 'array'], 'units.*' => ['nullable', 'integer', 'min:0'],
            'cash' => ['nullable', 'numeric', 'min:0'], 'reason' => ['nullable', 'string', 'max:40'],
        ]);

        return $this->done(function () use ($parcel, $said): string {
            $asked = [
                'parcel' => $parcel, 'kind' => StepOfAParcel::from($said['kind']), 'form' => $said['form'], 'units' => array_map(intval(...), $said['units'] ?? []),
                'wantedOn' => isset($said['wanted_on']) ? Carbon::parse($said['wanted_on']) : null, 'note' => $said['note'] ?? null, 'by' => auth('admin')->id(), 'cash' => (float) ($said['cash'] ?? 0),
            ];
            $step = filled($said['number_there'] ?? null) ? $this->steps->writeDown(...$asked, numberThere: $said['number_there']) : $this->steps->ask(...$asked, reason: $said['reason'] ?? null);

            return translate($step->kind->labelKey()) . ': ' . translate($step->state->labelKey());
        });
    }

    public function settle(Request $request, int $id, int $step): RedirectResponse
    {
        $held = CarrierParcelStep::where('provider_fulfillment_id', $id)->findOrFail($step);
        $said = $request->validate(['was_done' => ['required', 'boolean'], 'number_there' => ['nullable', 'required_if:was_done,1', 'string', 'max:120'], 'checked' => ['required', 'string', 'max:500']]);

        return $this->done(function () use ($held, $request, $said): string {
            $this->steps->settle($held, $request->boolean('was_done'), $said['number_there'] ?? null, $said['checked'], by: auth('admin')->id());

            return translate('it_is_written_down');
        });
    }

    public function look(Request $request, int $id, int $step): RedirectResponse
    {
        $held = CarrierParcelStep::where('provider_fulfillment_id', $id)->findOrFail($step);
        $said = $request->validate([
            'line' => ['required', 'integer', 'min:1'], 'seen' => ['required', 'array:' . implode(',', array_column(ConditionOfReturnedGoods::cases(), 'value'))], 'seen.*' => ['nullable', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->done(function () use ($held, $said): string {
            $this->goods->look($held, (int) $said['line'], array_map(intval(...), $said['seen']), $said['note'] ?? null, by: auth('admin')->id());

            return translate('it_is_written_down');
        });
    }
}
