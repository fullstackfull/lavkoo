@extends('layouts.admin.app')

@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Models\OperationalCostInvoice')
@use('App\Services\DirectSupply\SupplierBills')
@use('App\Services\DirectSupply\Support\SupplyWords')

@section('title', SupplyWords::of('supplier_' . $bill->kind) . ' ' . $invoice->invoice_number)

@section('content')
    <x-k.area name="costs" script />
    @php
        $isVoid = $invoice->status === OperationalCostInvoice::STATUS_VOID;
        $isApproved = $invoice->status === OperationalCostInvoice::STATUS_APPROVED;
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="SupplyWords::of('supplier_' . $bill->kind) . ' ' . $invoice->invoice_number" :subtitle="$bill->supplier?->name" :back="route('admin.odoo.purchases.bills.index')" :back-label="translate('bills_of_suppliers')">
            @if ($invoice->file_path)<x-slot:actions><a class="k-btn k-btn--secondary" href="{{ route('admin.odoo.purchases.bills.paper', $invoice->id) }}"><x-k.icon name="download" :size="16" />{{ translate('file_of_the_bill') }}</a></x-slot:actions> @endif
        </x-k.page-header>
        @include('admin-views.odoo.purchases._ways')

        @if ($invoice->duplicate_of_id)
            <p class="k-cost-word is-warning" role="alert"><x-k.icon name="copy" :size="17" /><span>{{ translate('this_invoice_looks_like_another') }} <a href="{{ route('admin.operational-costs.invoices.show', $invoice->id) }}">{{ translate('look_and_decide') }}</a></span></p>
        @endif
        @if ($hasTax && $bill->tax_state === SupplierBills::TAX_UNDECIDED && !$isVoid)
            <p class="k-cost-word is-warning" role="note"><x-k.icon name="alert" :size="17" /><span>{{ translate('the_tax_of_this_bill_help') }}</span></p>
        @endif

        <div class="k-weigh">
            <div class="k-weigh__main">
                <section class="k-beside" aria-label="{{ translate('invoice_lines') }}">
                    <h2>{{ translate('invoice_lines') }}</h2>
                    <p class="k-cost-help">{{ translate('divide_a_bill_help') }}</p>
                    <ol>
                        @foreach ($invoice->items as $item)
                            <li @class(['is-open' => !$left[$item->id]->isZero()])>
                                <div class="k-beside__theirs">
                                    <span class="k-beside__no">{{ $item->line_no }}</span>
                                    <div><b>{{ SupplyWords::of('bill_line_' . SupplierBills::kindOf($item->cost_component)) }}</b>@if ($item->description)<span><bdi>{{ $item->description }}</bdi></span>@endif
                                        <small><span>{{ translate('quantity') }}: <span class="k-num">{{ CostFormat::figure($item->quantity) }}</span></span>@if ($item->sku)<bdi>{{ $item->sku }}</bdi>@endif @if ($item->external_reference)<bdi>{{ $item->external_reference }}</bdi>@endif
                                            @if ($item->tax_amount !== null)<span>{{ translate('tax') }}: <span class="k-num">{{ CostFormat::amount($item->tax_amount, $invoice->currency) }}</span></span>@endif</small></div>
                                    <strong class="k-num">{{ CostFormat::amount($item->amount, $invoice->currency) }}</strong>
                                </div>
                                <div class="k-beside__between"><b class="k-num">{{ CostFormat::amount($left[$item->id], $invoice->currency) }}</b><em>{{ translate('not_divided_yet') }}</em></div>
                                <div class="k-beside__ours">
                                    @forelse ($shares[$item->id] ?? [] as $share)
                                        <p><a href="{{ route('admin.odoo.purchases.orders.show', $share->line->direct_order_id) }}"><bdi>{{ $share->line->directOrder->reference }}</bdi></a> <bdi>{{ $share->line->sku ?: $share->line->description }}</bdi> <span class="k-num">×{{ CostFormat::figure($share->quantity) }}</span> <b class="k-num">{{ CostFormat::amount($share->amount, $share->currency) }}</b>@if ($share->counts) <span>{{ translate('in_the_costs') }}</span>@endif</p>
                                    @empty
                                        <p>{{ translate('this_line_is_for_no_request_yet') }}</p>
                                    @endforelse
                                </div>
                                @if (!$isVoid && !$left[$item->id]->isZero() && $lines->isNotEmpty())
                                    <form method="POST" action="{{ route('admin.odoo.purchases.bills.divide', [$invoice->id, $item->id]) }}" class="k-beside__decide is-line">
                                        @csrf
                                        <select class="k-select" name="line_id" required aria-label="{{ translate('line_of_a_request') }}">
                                            <option value="">{{ translate('line_of_a_request') }}</option>
                                            @foreach ($lines as $line)<option value="{{ $line->id }}">{{ sideBySide([$line->directOrder->reference, $line->sku ?: $line->description ?: '#' . $line->product_id, '×' . CostFormat::figure($line->quantity)]) }}</option>@endforeach
                                        </select>
                                        <input class="k-input" type="number" min="0" step="any" name="quantity" aria-label="{{ translate('quantity') }}" placeholder="{{ translate('quantity') }}">
                                        <input class="k-input" type="number" min="0" step="any" name="amount" aria-label="{{ translate('amount') }}" placeholder="{{ translate('amount') }}">
                                        <button class="k-btn" type="submit">{{ translate('divide') }}</button>
                                    </form>
                                    @if (SupplierBills::kindOf($item->cost_component) !== SupplierBills::GOODS && $lines->count() > 1)
                                        <details class="k-beside__decide"><summary>{{ translate('divide_by_the_cost_of_the_goods') }}</summary>
                                            <form method="POST" action="{{ route('admin.odoo.purchases.bills.divide-by-cost', [$invoice->id, $item->id]) }}" class="k-fields">
                                                @csrf
                                                @foreach ($lines as $line)<label><input class="form-check-input" type="checkbox" name="line_ids[]" value="{{ $line->id }}"> <bdi>{{ sideBySide([$line->directOrder->reference, $line->sku ?: $line->description]) }}</bdi></label>@endforeach
                                                <button class="k-btn" type="submit">{{ translate('divide') }}</button>
                                            </form>
                                        </details>
                                    @endif
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </section>
            </div>

            <aside class="k-weigh__side">
                <x-k.pane class="k-sheeted" :title="CostLabels::of('invoice_status', $invoice->status)">
                    <x-k.facts lines :items="[
                        [translate('total'), CostFormat::amount($invoice->total, $invoice->currency)],
                        [translate('tax'), $hasTax ? CostFormat::amount($invoice->tax_total, $invoice->currency) : null],
                        [translate('still_to_pay'), $unpaid === null ? null : CostFormat::amount($unpaid, $invoice->currency)],
                        [translate('Invoice_Date'), dateForItsReaders($invoice->invoice_date, 'j M Y')],
                        [translate('pay_until'), $bill->due_on ? dateForItsReaders($bill->due_on, 'j M Y') : null],
                        [translate('company'), $company],
                        [translate('the_tax_of_this_bill'), SupplyWords::of('bill_tax_' . $bill->tax_state)],
                        [translate('bill_it_puts_right'), $bill->corrects_invoice_id ? '#' . $bill->corrects_invoice_id : null],
                        [translate('note'), $invoice->notes],
                    ]" />
                    @if ($mayChange)
                        <form method="POST" action="{{ route('admin.odoo.purchases.bills.approve', $invoice->id) }}">@csrf<button class="k-btn k-btn--primary" type="submit">{{ translate('approve') }}</button></form>
                        <p class="k-cost-help">{{ translate('approve_a_bill_help') }}</p>
                    @endif
                    @if ($isApproved && $bill->kind === SupplierBills::BILL)
                        <a class="k-btn" href="{{ route('admin.odoo.purchases.bills.create', ['corrects' => $invoice->id]) }}">{{ translate('add_their_credit_note') }}</a>
                    @endif
                </x-k.pane>

                @unless ($isVoid)
                    <x-k.pane class="k-sheeted" :title="translate('the_tax_of_this_bill')">
                        <form method="POST" action="{{ route('admin.odoo.purchases.bills.tax', $invoice->id) }}" class="k-fields">
                            @csrf
                            <select class="k-select" name="tax_state" aria-label="{{ translate('the_tax_of_this_bill') }}">@foreach ($taxStates as $taxState)<option value="{{ $taxState }}" @selected($bill->tax_state === $taxState)>{{ SupplyWords::of('bill_tax_' . $taxState) }}</option>@endforeach</select>
                            <button class="k-btn" type="submit">{{ translate('save_the_decision') }}</button>
                        </form>
                    </x-k.pane>
                @endunless

                @if ($mayChange)
                    <x-k.pane class="k-sheeted" :title="translate('make_it_void')">
                        <form method="POST" action="{{ route('admin.odoo.purchases.bills.void', $invoice->id) }}" class="k-fields">
                            @csrf
                            <input class="k-input" name="reason" required maxlength="500" aria-label="{{ translate('why') }}" placeholder="{{ translate('why') }}">
                            <button class="k-btn k-btn--danger" type="submit">{{ translate('make_it_void') }}</button>
                        </form>
                    </x-k.pane>
                @endif
            </aside>
        </div>
    </div>
@endsection
