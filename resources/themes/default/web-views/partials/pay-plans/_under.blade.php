{{-- What may be paid later under this price. Drawn by resources/assets/lavkoo/areas/pay-plans.js from the answer of the server; without an answer it closes. Nothing of it stands on a page of a shop that
     shows no plan here. $place: product | cart; $ask: the address that answers. --}}
@if (app(\App\Services\Payments\PayPlans\PlansUnderAPrice::class)->mayStandAt(place: $place))
    @php($__window = 'lk-later-' . \Illuminate\Support\Str::random(6))
    <lk-later class="lk-later is-asking" data-ask="{{ $ask }}" role="group" aria-label="{{ translate('pay_plan_pay_later') }}">
        <div class="lk-later__names" data-later-names hidden></div>
        <div class="lk-later__plans" data-later-plans aria-live="polite"><x-lk.bones of="row" /></div>
        <button type="button" class="lk-btn is-text lk-later__more" data-later-more data-one="{{ translate('pay_plan_how_it_works') }}" data-several="{{ translate('pay_plan_compare_the_plans') }}" hidden></button>
        <x-lk.window :id="$__window" kind="dialog" wide="980" class="lk-later__window" :title="translate('pay_plan_compare_the_plans')" :text="translate('pay_plan_the_provider_decides_when_you_pay')">
            <table class="lk-later__table">
                <thead><tr>
                    <th scope="col">{{ translate('pay_plan_provider') }}</th><th scope="col">{{ translate('pay_plan_today') }}</th><th scope="col">{{ translate('pay_plan_then') }}</th>
                    <th scope="col">{{ translate('pay_plan_number_of_payments') }}</th><th scope="col">{{ translate('pay_plan_total') }}</th><th scope="col">{{ translate('pay_plan_fees') }}</th>
                    <th scope="col">{{ translate('pay_plan_length') }}</th><th scope="col">{{ translate('pay_plan_terms') }}</th>
                </tr></thead>
                <tbody data-later-rows></tbody>
            </table>
        </x-lk.window>
    </lk-later>
@endif
