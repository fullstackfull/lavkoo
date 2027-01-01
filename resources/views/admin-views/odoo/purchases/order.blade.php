@extends('layouts.admin.app')

@use('App\Enums\DirectSupply\DirectOrderState')
@use('App\Enums\DirectSupply\SupplyRole')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Services\DirectSupply\DirectDeliveries')
@use('App\Services\DirectSupply\Support\SupplyWords')

@section('title', $order->reference)

@section('content')
    <x-k.area name="costs" script />
    @php
        $isOpen = $state !== DirectOrderState::CalledOff;
        $wasAsked = $isOpen && !$state->isBeforeTheRequest();
        $isOurs = $order->role === \App\Enums\DirectSupply\SupplyRole::BuysAndSells->value;
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="$order->reference" :subtitle="$order->supplier?->name" :back="route('admin.odoo.purchases.orders.index')" :back-label="translate('requests_to_suppliers')" />
        @include('admin-views.odoo.purchases._ways')

        <div class="k-weigh">
            <div class="k-weigh__main">
                <section class="k-beside" aria-label="{{ translate('what_the_order_asked_for') }}">
                    <h2>{{ translate('what_the_order_asked_for') }}</h2>
                    <ol>
                        @foreach ($order->lines as $line)
                            <li>
                                <div class="k-beside__theirs">
                                    <span class="k-beside__no">{{ $loop->iteration }}</span>
                                    <div><b><bdi>{{ $line->description ?: $line->sku ?: '#' . $line->product_id }}</bdi></b>
                                        <small><span>{{ translate('quantity') }}: <span class="k-num">{{ CostFormat::figure($line->quantity) }}</span></span>@if ($line->sku)<bdi>{{ $line->sku }}</bdi>@endif
                                            @if (CostFormat::isPositive($line->quantity_called_off))<span>{{ translate('direct_order_state_called_off') }}: <span class="k-num">{{ CostFormat::figure($line->quantity_called_off) }}</span></span>@endif</small></div>
                                    <strong class="k-num">{{ CostFormat::amount($line->unit_cost, $line->currency) }}</strong>
                                </div>
                                <div class="k-beside__between">
                                    @php $bill = $line->shares->where('kind', 'goods')->where('counts', true); @endphp
                                    <em>{{ translate(!$isOurs ? 'supply_role_mediates' : ($bill->isEmpty() ? 'estimated_cost_waiting_for_the_bill' : 'the_bill_came')) }}</em>
                                </div>
                                <div class="k-beside__ours">
                                    @forelse ($line->deliveries as $delivery)
                                        <p><span>{{ SupplyWords::of('delivery_' . $delivery->kind) }}: <span class="k-num">{{ CostFormat::figure($delivery->quantity) }}</span></span> <bdi>{{ $delivery->reference }}</bdi> @if ($delivery->happened_at)<time datetime="{{ $delivery->happened_at->toDateString() }}">{{ dateForItsReaders($delivery->happened_at, 'j M Y') }}</time>@endif</p>
                                    @empty
                                        <p>{{ translate('nothing_was_sent_yet') }}</p>
                                    @endforelse
                                    @foreach ($line->claims as $claim)
                                        <p><x-k.icon name="alert" :size="15" /><span>{{ translate('claim_on_the_supplier') }}: {{ sideBySide([SupplyWords::of('claim_reason_' . $claim->reason), SupplyWords::of('claim_state_' . $claim->state)]) }}</span> <b class="k-num">{{ CostFormat::amount($claim->amount, $claim->currency) }}</b></p>
                                    @endforeach
                                </div>
                                @if ($wasAsked)
                                    <form method="POST" action="{{ route('admin.odoo.purchases.orders.delivery', [$order->id, $line->id]) }}" class="k-beside__decide is-line">
                                        @csrf
                                        <select class="k-select" name="kind" aria-label="{{ translate('what_happened') }}">@foreach ([DirectDeliveries::SHIPPED, DirectDeliveries::DELIVERED, DirectDeliveries::RETURNED] as $kind)<option value="{{ $kind }}">{{ SupplyWords::of('delivery_' . $kind) }}</option>@endforeach</select>
                                        <input class="k-input" type="number" min="0" step="any" name="quantity" required aria-label="{{ translate('quantity') }}" placeholder="{{ translate('quantity') }}">
                                        <input class="k-input" name="reference" required maxlength="120" aria-label="{{ translate('number_of_the_paper') }}" placeholder="{{ translate('number_of_the_paper') }}">
                                        <input class="k-input" name="tracking_number" maxlength="120" aria-label="{{ translate('tracking_number') }}" placeholder="{{ translate('tracking_number') }}">
                                        <button class="k-btn" type="submit">{{ translate('save') }}</button>
                                    </form>
                                    @if ($isOurs)
                                        <form method="POST" action="{{ route('admin.odoo.purchases.orders.claim', [$order->id, $line->id]) }}" class="k-beside__decide is-line">
                                            @csrf
                                            <select class="k-select" name="reason" aria-label="{{ translate('why_the_supplier_owes_it') }}">@foreach ($claimReasons as $reason)<option value="{{ $reason }}">{{ SupplyWords::of('claim_reason_' . $reason) }}</option>@endforeach</select>
                                            <input class="k-input" type="number" min="0" step="any" name="quantity" required aria-label="{{ translate('quantity') }}" placeholder="{{ translate('quantity') }}">
                                            <input class="k-input" type="number" min="0" step="any" name="amount" aria-label="{{ translate('amount') }}" placeholder="{{ translate('amount') }}">
                                            <input class="k-input" name="reference" required maxlength="120" aria-label="{{ translate('number_of_the_paper') }}" placeholder="{{ translate('number_of_the_paper') }}">
                                            <button class="k-btn" type="submit">{{ translate('ask_it_back') }}</button>
                                        </form>
                                    @endif
                                @endif
                                @if ($isOpen && $isOurs)
                                    <form method="POST" action="{{ route('admin.odoo.purchases.orders.cost', [$order->id, $line->id]) }}" class="k-beside__decide is-line">
                                        @csrf
                                        <input class="k-input" type="number" min="0" step="any" name="unit_cost" required value="{{ CostFormat::figure($line->unit_cost) === CostFormat::DASH ? '' : CostFormat::figure($line->unit_cost) }}" aria-label="{{ translate('cost_of_one') }}" placeholder="{{ translate('cost_of_one') }}">
                                        <button class="k-btn" type="submit">{{ translate('the_supplier_said_this_cost') }}</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </section>
            </div>

            <aside class="k-weigh__side">
                <x-k.pane class="k-sheeted" :title="translate('state')">
                    <x-k.badge :tone="$state->tone()">{{ $state->label() }}</x-k.badge>
                    <x-k.facts lines :items="[
                        [translate('what_the_shop_is_in_it'), SupplyRole::from($order->role)->label()],
                        [translate('who_sends_the_request'), SupplyWords::of('request_sent_by_' . $order->request_sent_by)],
                        [translate('number_at_the_supplier'), $order->supplier_order_number],
                        [translate('tracking_number'), $order->tracking_number],
                        [translate('carrier'), $order->carrier],
                        [translate('sales_channel'), CostLabels::channel($order->sales_channel)],
                        [translate('why'), $order->called_off_why],
                    ]" />
                    <a class="k-btn" href="{{ route('admin.odoo.purchases.sales.show', [$order->sale_type, $order->sale_id]) }}">{{ translate('open_the_sale') }}</a>
                </x-k.pane>

                @if ($state === DirectOrderState::Draft && $order->request_sent_by === 'shop')
                    <x-k.pane class="k-sheeted" :title="translate('the_supplier_was_asked')">
                        <form method="POST" action="{{ route('admin.odoo.purchases.orders.sent', $order->id) }}" class="k-fields">
                            @csrf
                            <p class="k-cost-help">{{ translate('the_supplier_was_asked_help') }}</p>
                            <x-k.field :label="translate('number_at_the_supplier')" for="number-sent"><input class="k-input" id="number-sent" name="supplier_order_number" maxlength="120"></x-k.field>
                            <button class="k-btn k-btn--primary" type="submit">{{ translate('mark_as_sent') }}</button>
                        </form>
                    </x-k.pane>
                @elseif ($wasAsked && $order->accepted_at === null)
                    <x-k.pane class="k-sheeted" :title="translate('the_supplier_accepted')">
                        <form method="POST" action="{{ route('admin.odoo.purchases.orders.accepted', $order->id) }}" class="k-fields">
                            @csrf
                            <x-k.field :label="translate('number_at_the_supplier')" for="number-accepted" required><input class="k-input" id="number-accepted" name="supplier_order_number" maxlength="120" required value="{{ $order->supplier_order_number }}"></x-k.field>
                            <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
                        </form>
                    </x-k.pane>
                @endif

                <x-k.pane class="k-sheeted" :title="translate('collected_from_the_customer')">
                    <p class="k-cost-help">{{ translate('collected_from_the_customer_help') }}</p>
                    <x-k.facts lines :items="$order->collections->map(fn ($row): array => [sideBySide([SupplyWords::of('collection_' . $row->kind), SupplyWords::of('collected_by_' . $row->collected_by)]), CostFormat::amount($row->amount, $row->currency)])->all()" />
                    <details>
                        <summary>{{ translate('add') }}</summary>
                        <form method="POST" action="{{ route('admin.odoo.purchases.orders.collection', $order->id) }}" class="k-fields">
                            @csrf
                            <x-k.field :label="translate('what_happened')" for="collection-kind"><select class="k-select" id="collection-kind" name="kind">@foreach (\App\Services\DirectSupply\DirectCollections::KINDS as $kind)<option value="{{ $kind }}">{{ SupplyWords::of('collection_' . $kind) }}</option>@endforeach</select></x-k.field>
                            <x-k.field :label="translate('who_took_the_money')" for="collection-by"><select class="k-select" id="collection-by" name="collected_by">@foreach ($collectors as $by)<option value="{{ $by }}">{{ SupplyWords::of('collected_by_' . $by) }}</option>@endforeach</select></x-k.field>
                            <x-k.field :label="translate('amount')" for="collection-amount" required><input class="k-input" type="number" min="0" step="any" id="collection-amount" name="amount" required></x-k.field>
                            <x-k.field :label="translate('Currency')" for="collection-currency" required><input class="k-input" id="collection-currency" name="currency" maxlength="3" required value="{{ $order->currency }}" dir="ltr"></x-k.field>
                            @include('admin-views.odoo.purchases._day', ['name' => 'happened_on', 'label' => translate('Day'), 'isNeeded' => true, 'value' => now()->toDateString()])
                            <x-k.field :label="translate('number_of_the_paper')" for="collection-reference" required><input class="k-input" id="collection-reference" name="reference" maxlength="120" required></x-k.field>
                            <button class="k-btn" type="submit">{{ translate('save') }}</button>
                        </form>
                    </details>
                </x-k.pane>

                @if ($isOpen)
                    <x-k.pane class="k-sheeted" :title="translate('call_it_off')">
                        <p class="k-cost-help">{{ translate('call_it_off_help') }}</p>
                        <form method="POST" action="{{ route('admin.odoo.purchases.orders.call-off', $order->id) }}" class="k-fields">
                            @csrf
                            @foreach ($order->lines as $line)
                                <x-k.field :label="$line->description ?: $line->sku ?: '#' . $line->product_id" :for="'off-' . $line->id"><input class="k-input" type="number" min="0" step="any" id="off-{{ $line->id }}" name="quantities[{{ $line->id }}]" placeholder="{{ translate('all_that_is_open') }}"></x-k.field>
                            @endforeach
                            <x-k.field :label="translate('why')" for="off-why" required><input class="k-input" id="off-why" name="why" maxlength="500" required></x-k.field>
                            @if ($wasAsked)<label><input class="form-check-input" type="checkbox" name="supplier_agreed" value="1"> {{ translate('the_supplier_agreed') }}</label>@endif
                            <button class="k-btn k-btn--danger" type="submit">{{ translate('call_it_off') }}</button>
                        </form>
                    </x-k.pane>
                @endif
            </aside>
        </div>
    </div>
@endsection
