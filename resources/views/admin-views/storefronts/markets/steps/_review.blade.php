<x-k.card :title="translate('selling_in_this_market')" class="mb-3">
    <p class="mb-3">{{ $setup['unmet'] === [] ? translate('everything_this_market_needs_is_on_record') : translate('this_market_cannot_be_marked_ready_while_something_above_is_missing') }}</p>
    <p class="fs-12 text-muted mb-3">{{ translate('marking_it_ready_and_activating_it_are_done_on_the_page_of_the_storefronts_and_the_apps_follow_the_same_state') }}</p>
    <a class="btn btn-primary btn-sm" href="{{ route('admin.storefronts.index') }}#storefront-{{ $code }}">{{ translate('storefronts') }}</a>
</x-k.card>
@if ($setup['may_be_changed'])
    <x-k.card :title="$isRetired ? translate('take_the_market_back') : translate('retire_the_market')" class="mb-3">
        <p class="fs-12 text-muted mb-3">{{ $isRetired
            ? translate('it_comes_back_in_the_state_it_was_left_in_and_opens_nothing_by_itself')
            : translate('a_retired_market_cannot_be_reached_or_opened_and_its_orders_balances_and_invoices_stay_as_they_are') }}</p>
        @if ($isRetired)
            <form method="POST" action="{{ route('admin.storefronts.markets.restore', $code) }}" data-move="restore">@csrf
                <label class="form-label fs-12" for="restore-reason">{{ translate('why') }}</label>
                <input class="form-control form-control-sm mb-2" id="restore-reason" name="reason" required maxlength="191">
                <x-k.step-up id="restore" action="store_switch" :words="false" />
                <button class="btn btn-primary btn-sm" type="submit">{{ translate('take_the_market_back') }}</button>
            </form>
        @else
            <form method="POST" action="{{ route('admin.storefronts.markets.retire', $code) }}" data-move="retire">@csrf
                <label class="form-label fs-12" for="retire-reason">{{ translate('why') }}</label>
                <input class="form-control form-control-sm mb-2" id="retire-reason" name="reason" required maxlength="191">
                <x-k.step-up id="retire" action="store_switch" :words="false" />
                <button class="btn btn-outline-danger btn-sm" type="submit">{{ translate('retire_the_market') }}</button>
            </form>
        @endif
        @if (!$setup['is_shipped'])
            <form class="border-top pt-3 mt-3" method="POST" action="{{ route('admin.storefronts.markets.delete', $code) }}" data-move="delete">@csrf
                <label class="form-label fs-12" for="delete-reason">{{ translate('why') }}</label>
                <input class="form-control form-control-sm mb-2" id="delete-reason" name="reason" required maxlength="191">
                <p class="fs-12 text-muted mb-3">{{ translate('it_is_refused_when_a_single_order_customer_product_balance_or_any_other_record_names_it') }}</p>
                <x-k.step-up id="delete" action="store_switch" :words="false" />
                <button class="btn btn-outline-danger btn-sm" type="submit">{{ translate('delete_a_market_nothing_names') }}</button>
            </form>
        @endif
    </x-k.card>
@endif
