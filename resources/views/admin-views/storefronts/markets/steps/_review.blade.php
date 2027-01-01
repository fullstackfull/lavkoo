<x-k.part :title="translate('selling_in_this_market')">
    <div class="k-threshold">
        <span @class(['k-gate', 'is-' . $setup['state'], 'is-open' => $setup['state'] === \App\Services\Storefront\StorefrontLifecycle::ACTIVE])><span class="k-gate__arch" style="--k-built: {{ max(12, 100 - count($setup['unmet']) * 11) }}%" aria-hidden="true"><i></i><i></i></span></span>
        <div>
            <p><b>{{ $setup['unmet'] === [] ? translate('everything_this_market_needs_is_on_record') : translate('this_market_cannot_be_marked_ready_while_something_above_is_missing') }}</b></p>
            <p>{{ translate('marking_it_ready_and_activating_it_are_done_on_the_page_of_the_storefronts_and_the_apps_follow_the_same_state') }}</p>
            <x-k.button variant="primary" :href="route('admin.storefronts.index') . '#storefront-' . $code">{{ translate('open_the_page_of_the_storefronts') }}</x-k.button>
        </div>
    </div>
</x-k.part>
@if ($needs !== [])
    @include('admin-views.storefronts.markets.partials._needs')
@endif
@if ($setup['may_be_changed'])
    <x-k.part :title="translate('what_else_can_be_done_with_this_market')">
        @if ($isRetired)
            <details class="k-deed" open><summary><x-k.icon name="undo" :size="19" />{{ translate('take_the_market_back') }}</summary>
                <form method="POST" action="{{ route('admin.storefronts.markets.restore', $code) }}" data-move="restore">@csrf
                    <p>{{ translate('it_comes_back_in_the_state_it_was_left_in_and_opens_nothing_by_itself') }}</p>
                    <x-k.field :label="translate('why')" for="restore-reason" required><input class="form-control" id="restore-reason" name="reason" required maxlength="191"></x-k.field>
                    <x-k.step-up id="restore" action="store_switch" :words="false" />
                    <x-k.button type="submit" variant="primary">{{ translate('take_the_market_back') }}</x-k.button>
                </form>
            </details>
        @else
            <details class="k-deed"><summary><x-k.icon name="archive" :size="19" />{{ translate('retire_the_market') }}</summary>
                <form method="POST" action="{{ route('admin.storefronts.markets.retire', $code) }}" data-move="retire">@csrf
                    <p>{{ translate('a_retired_market_cannot_be_reached_or_opened_and_its_orders_balances_and_invoices_stay_as_they_are') }}</p>
                    <x-k.field :label="translate('why')" for="retire-reason" required><input class="form-control" id="retire-reason" name="reason" required maxlength="191"></x-k.field>
                    <x-k.step-up id="retire" action="store_switch" :words="false" />
                    <x-k.button type="submit" variant="danger">{{ translate('retire_the_market') }}</x-k.button>
                </form>
            </details>
        @endif
        @if (!$setup['is_shipped'])
            <details class="k-deed"><summary><x-k.icon name="trash" :size="19" />{{ translate('delete_a_market_nothing_names') }}</summary>
                <form method="POST" action="{{ route('admin.storefronts.markets.delete', $code) }}" data-move="delete">@csrf
                    <p>{{ translate('it_is_refused_when_a_single_order_customer_product_balance_or_any_other_record_names_it') }}</p>
                    <x-k.field :label="translate('why')" for="delete-reason" required><input class="form-control" id="delete-reason" name="reason" required maxlength="191"></x-k.field>
                    <x-k.step-up id="delete" action="store_switch" :words="false" />
                    <x-k.button type="submit" variant="danger">{{ translate('delete_a_market_nothing_names') }}</x-k.button>
                </form>
            </details>
        @endif
    </x-k.part>
@endif
