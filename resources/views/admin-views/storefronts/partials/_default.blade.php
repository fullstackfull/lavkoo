{{--
    I2-17: moving the platform's DEFAULT storefront, which is an authorised and audited admin action and no longer only a console
    command. The service refuses a market that may not sell yet, so the form is offered only where it would be accepted; the market
    that IS the default offers the withdrawal instead, which puts the configured default back in force.
--}}
@use('App\Services\Storefront\StorefrontLifecycle')
@if ($canMoveTheDefault)
    @if ($storefront['is_default'])
        <details class="k-deed" @if (old('_step') === 'default-withdraw') open @endif><summary><x-k.icon name="undo" :size="19" />{{ translate('withdraw_the_recorded_default_storefront') }}</summary>
            <form method="POST" action="{{ route('admin.storefronts.default.withdraw') }}">@csrf
                <input type="hidden" name="_step" value="default-withdraw">
                <x-k.field :label="translate('why_the_recorded_default_storefront_is_withdrawn')" for="default-withdraw-reason" required>
                    <input class="form-control" id="default-withdraw-reason" name="reason" required maxlength="191" value="{{ old('_step') === 'default-withdraw' ? old('reason') : '' }}">
                </x-k.field>
                <x-k.step-up id="default-withdraw" />
                <x-k.second-approver action="store_switch" :words="false" />
                <x-k.button type="submit" variant="primary">{{ translate('withdraw_the_recorded_default_storefront') }}</x-k.button>
            </form>
        </details>
    @elseif ($state === StorefrontLifecycle::ACTIVE && $unmet === [])
        <details class="k-deed" @if ($wasSent('default')) open @endif><summary><x-k.icon name="star" :size="19" />{{ translate('make_this_the_default_storefront') }}</summary>
            <form method="POST" action="{{ route('admin.storefronts.default.change', $country) }}">@csrf
                <input type="hidden" name="_step" value="default-{{ $country }}">
                <p class="k-inside__plain">{{ translate('only_visitors_who_have_not_chosen_a_country_are_moved_and_every_order_balance_invoice_customer_and_stock_stays_with_its_own_country') }}</p>
                <x-k.field :label="translate('why_it_becomes_the_default_storefront')" :for="'default-' . $country . '-reason'" required>
                    <input class="form-control" id="default-{{ $country }}-reason" name="reason" required maxlength="191" value="{{ $typed('default', 'reason') }}">
                </x-k.field>
                <x-k.step-up :id="'default-' . $country" />
                <x-k.second-approver action="store_switch" :words="false" />
                <x-k.button type="submit" variant="primary">{{ translate('make_this_the_default_storefront') }}</x-k.button>
            </form>
        </details>
    @endif
@endif
