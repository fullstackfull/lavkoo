<x-k.card :title="translate('selling')" class="mb-3">
    <p>{{ $setup['unmet'] === [] ? translate('everything_this_market_needs_is_on_record') : translate('this_market_cannot_be_marked_ready_while_something_above_is_missing') }}</p>
    <p class="fs-12 text-muted">{{ translate('marking_it_ready_and_activating_it_are_done_on_the_page_of_the_storefronts_and_the_apps_follow_the_same_state') }}</p>
    <a class="btn btn-primary btn-sm" href="{{ route('admin.storefronts.index') }}#storefront-{{ $code }}">{{ translate('storefronts') }}</a>
</x-k.card>
@if ($setup['may_be_changed'])
    <x-k.card :title="$isRetired ? translate('take_the_market_back') : translate('retire_the_market')" class="mb-3">
        <p class="fs-12 text-muted">{{ $isRetired
            ? translate('it_comes_back_in_the_state_it_was_left_in_and_opens_nothing_by_itself')
            : translate('a_retired_market_cannot_be_reached_or_opened_and_its_orders_balances_and_invoices_stay_as_they_are') }}</p>
        @php $steps = $isRetired ? ['restore' => ['take_the_market_back', 'btn-primary']] : ['retire' => ['retire_the_market', 'btn-outline-danger']]; @endphp
        @if (!$setup['is_shipped'])
            @php $steps['delete'] = ['delete_a_market_nothing_names', 'btn-outline-danger']; @endphp
        @endif
        @foreach ($steps as $move => [$label, $look])
            <form class="{{ $loop->first ? '' : 'border-top pt-3 mt-3' }}" method="POST" action="{{ route('admin.storefronts.markets.' . $move, $code) }}" data-move="{{ $move }}">@csrf
                <label class="form-label fs-12" for="{{ $move }}-reason">{{ translate('why') }}</label>
                <input class="form-control form-control-sm mb-2" id="{{ $move }}-reason" name="reason" required maxlength="191">
                @if ($move === 'delete')
                    <p class="fs-12 text-muted">{{ translate('it_is_refused_when_a_single_order_customer_product_balance_or_any_other_record_names_it') }}</p>
                @endif
                <x-k.step-up :id="$move" />
                <x-k.second-approver :id="$move" action="store_switch" :words="false" />
                <button class="btn {{ $look }} btn-sm" type="submit">{{ translate($label) }}</button>
            </form>
        @endforeach
    </x-k.card>
@endif
