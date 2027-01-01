{{-- Where the money of each account is booked belongs to the part "Settlements", which has pages of its own. --}}
@if ($assignments === [])
    @include('admin-views.payments.gateways.sections._no-markets')
@elseif ($seesSettlements)
    <section class="k-pane k-pay-pad">
        <h2 class="k-title">{{ translate('gateway_section_accounting') }}</h2>
        <p class="k-pay-quiet">{{ translate('each_account_has_its_own_settlement_rules') }}</p>
        <ul class="k-standing">
            @foreach ($accounts as $id => $account)
                <li><b>{{ $account->label }}</b><small>{{ sideBySide([$account->companyName, $account->externalMerchant]) }}</small><x-k.button size="sm" variant="ghost" :href="route('admin.payment-settlements.accounts.show', ['account' => $id])">{{ translate('see_its_settlements') }}</x-k.button></li>
            @endforeach
        </ul>
    </section>
@else
    <x-k.empty scene="card" :title="translate('the_settlements_are_not_switched_on_yet')" :text="translate('a_payment_runs_without_it_and_its_settlement_waits')" />
@endif
