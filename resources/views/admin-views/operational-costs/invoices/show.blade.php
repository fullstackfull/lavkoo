@extends('layouts.admin.app')

@use('App\Enums\OperationalCosts\CostComponent')
@use('App\Models\OperationalCostInvoice')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')

@section('title', translate('invoice') . ' ' . $invoice->invoice_number)

@section('content')
    <x-k.area name="costs" script />
    @php
        $isPurchase = $invoice->kind === 'purchase';
        $canApprove = in_array($invoice->status, [OperationalCostInvoice::STATUS_DRAFT, OperationalCostInvoice::STATUS_UNDER_REVIEW], true);
        $canVoid = in_array($invoice->status, [OperationalCostInvoice::STATUS_DRAFT, OperationalCostInvoice::STATUS_UNDER_REVIEW, OperationalCostInvoice::STATUS_DISPUTED], true);
        $isApproved = $invoice->status === OperationalCostInvoice::STATUS_APPROVED;
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('invoice') . ' ' . $invoice->invoice_number" :subtitle="CostLabels::listed([$invoice->party_name, CostLabels::invoiceKind($invoice->kind)])" :back="route('admin.operational-costs.invoices.index')" :back-label="translate('invoices_and_reconciliation')" />

        @include('admin-views.operational-costs.partials._module-state')

        @if ($invoice->status === OperationalCostInvoice::STATUS_VOID)
            <p class="k-cost-word" role="note"><x-k.icon name="close" :size="17" /><span>{{ translate('this_invoice_is_void_and_counts_for_nothing') }}</span></p>
        @endif

        @if ($twin)
            <div class="k-cost-word is-warning" role="alert"><x-k.icon name="copy" :size="17" /><div>
                <strong>{{ translate('this_invoice_looks_like_another') }}</strong>
                <a href="{{ route('admin.operational-costs.invoices.show', $twin->id) }}"><bdi>{{ $twin->invoice_number }}</bdi> (#{{ $twin->id }})</a>
                <p>{{ translate('same_company_currency_total_and_period') }} {{ translate('it_can_not_be_approved_until_a_person_confirms_it_is_not_a_copy') }}</p>
                <form method="POST" action="{{ route('admin.operational-costs.invoices.not-duplicate', $invoice->id) }}">@csrf
                    <button class="k-btn" type="submit">{{ translate('this_is_not_a_duplicate') }}</button>
                </form></div>
            </div>
        @endif

        @if ($heldForReceipt->isNotEmpty())
            <div class="k-cost-word is-warning" role="alert"><x-k.icon name="box" :size="17" /><div>
                <strong>{{ translate('this_invoice_looks_like_goods_already_received') }}</strong>
                <p>{{ translate('these_lines_look_like_goods_a_purchase_order_received') }}</p>
                <ul>
                    @foreach ($heldForReceipt as $held)
                        <li>{{ translate('line') }} {{ $held->line_no }}: {{ translate('purchase_order_line') }} #{{ $held->resembles_purchase_order_item_id }}</li>
                    @endforeach
                </ul>
                <form method="POST" action="{{ route('admin.operational-costs.invoices.not-duplicate', $invoice->id) }}">@csrf
                    <button class="k-btn" type="submit">{{ translate('this_is_a_separate_purchase') }}</button>
                </form></div>
            </div>
        @endif

        @unless ($itemsAddUp)
            <div class="k-cost-word is-warning" role="alert"><x-k.icon name="alert" :size="17" /><div>
                <strong>{{ translate('the_lines_do_not_add_up_to_the_invoice') }}</strong>
                <p>{{ CostLabels::listed([translate('lines_add_up_to') . ': ' . CostFormat::amount($itemsTotal, $invoice->currency), ($invoice->subtotal === null ? translate('invoice_total') : translate('subtotal')) . ': ' . CostFormat::amount($invoice->subtotal ?? $invoice->total, $invoice->currency)]) }}</p></div>
            </div>
        @endunless

        <div class="k-weigh">
            <div class="k-weigh__main">
                @unless ($isPurchase)
                    @include('admin-views.operational-costs.partials._scales', ['currency' => $invoice->currency, 'total' => $invoice->total, 'wait' => $isApproved ? translate('not_reconciled_yet') : translate('approve_the_invoice_first')])
                    <p class="k-cost-help">{{ $reconciliations->isNotEmpty() ? translate('reconciliation_explained') : ($isApproved ? translate('not_reconciled_yet_help') : translate('approve_the_invoice_first_help')) }} {{ translate('system_default_tolerance') }}: <span class="k-num">{{ percentInFigures(figure: $defaultTolerance) }}</span></p>
                @endunless

                <section class="k-beside" aria-label="{{ $isPurchase ? translate('invoice_lines') : translate('reconciliation_billed_against_estimated') }}">
                    <h2>{{ $isPurchase ? translate('invoice_lines') : translate('line_by_line') }}</h2>
                    @if ($items->isEmpty())
                        <x-k.empty scene="receipt" :title="translate('this_invoice_has_no_lines')" :text="translate('this_invoice_has_no_lines_help')" />
                    @else
                        <ol>
                            @foreach ($items as $item)
                                @php
                                    $row = $reconciliations[$item->id] ?? null;
                                    $isOpen = $row !== null && in_array($row->status, $openReconciliations, true);
                                @endphp
                                <li @class(['is-open' => $isOpen, 'is-' . ($row->status ?? 'alone')])>
                                    <div class="k-beside__theirs">
                                        <span class="k-beside__no">{{ $item->line_no }}</span>
                                        <div><b>{{ CostComponent::tryFrom($item->cost_component) ? translate(CostComponent::from($item->cost_component)->labelKey()) : $item->cost_component }}</b>
                                            @if ($item->description)<span><bdi>{{ $item->description }}</bdi></span>@endif
                                            <small>
                                                @if ($item->quantity !== null)<span>{{ translate('quantity') }}: <span class="k-num">{{ CostFormat::figure($item->quantity) }}</span></span>@endif
                                                @if ($item->external_reference)<bdi>{{ $item->external_reference }}</bdi>@endif
                                                @if ($item->service_date)<time datetime="{{ $item->service_date->toDateString() }}">{{ dateForItsReaders($item->service_date, 'j M Y') }}</time>@endif
                                            </small></div>
                                        <strong class="k-num">{{ CostFormat::amount($item->amount, $item->currency) }}</strong>
                                    </div>
                                    @if ($row !== null)
                                        <div class="k-beside__between">
                                            @if ($row->variance_amount !== null)<b class="k-num">{{ CostFormat::amount($row->variance_amount, $row->currency) }}</b>@endif
                                            @if ($row->variance_percent !== null)<span class="k-num">{{ CostFormat::percent($row->variance_percent) }}</span>@endif
                                            <em>{{ CostLabels::of('reconciliation_status', $row->status) }}</em>
                                        </div>
                                    @endif
                                    <div class="k-beside__ours">
                                        @if ($row !== null)
                                            <div>
                                                @if ($row->estimated_amount !== null)<strong class="k-num">{{ CostFormat::amount($row->estimated_amount, $row->currency) }}</strong>@else<span>{{ translate('no_estimate_beside_this_line') }}</span>@endif
                                                @if ($row->basis === 'statements')<small>{{ translate('compared_with_the_channel_statements_not_an_estimate') }}</small>@endif
                                                @if ($row->tolerance_percent !== null)<small>{{ translate('tolerance') }}: <span class="k-num">{{ CostFormat::percent($row->tolerance_percent) }}</span></small>@endif
                                            </div>
                                        @endif
                                        <p>
                                            @include('admin-views.operational-costs.partials._line-linked-to')
                                            <span>{{ CostLabels::of('invoice_item_match', $item->match_status) }}</span>
                                            @if ($item->entry_id)<span>{{ translate('cost_entry') }} <a href="{{ route('admin.operational-costs.entries.show', $item->entry_id) }}">#{{ $item->entry_id }}</a></span>@endif
                                        </p>
                                    </div>
                                    @if ($row?->resolution)
                                        <p class="k-beside__said"><x-k.icon name="check" :size="16" /><span><b>{{ CostLabels::of('reconciliation_resolution', $row->resolution) }}</b> <bdi>{{ $row->note }}</bdi></span></p>
                                    @elseif ($isOpen)
                                        <form method="POST" action="{{ route('admin.operational-costs.invoices.resolve', [$invoice->id, $row->id]) }}" class="k-beside__decide">@csrf
                                            <span class="k-beside__ask">{{ translate('decision') }}</span>
                                            <x-k.choose for="resolution-{{ $row->id }}" look="words" :label="translate('decision')">
                                                @foreach (CostLabels::values('reconciliation_resolution') as $resolution)
                                                    <x-k.choice :value="$resolution">{{ CostLabels::of('reconciliation_resolution', $resolution) }}</x-k.choice>
                                                @endforeach
                                            </x-k.choose>
                                            <select class="k-select" id="resolution-{{ $row->id }}" name="resolution" required aria-label="{{ translate('decision') }}">
                                                @foreach (CostLabels::values('reconciliation_resolution') as $resolution)
                                                    <option value="{{ $resolution }}">{{ CostLabels::of('reconciliation_resolution', $resolution) }}</option>
                                                @endforeach
                                            </select>
                                            <input class="k-input" name="note" required maxlength="500" aria-label="{{ translate('note') }}" placeholder="{{ translate('what_was_checked_and_decided') }}">
                                            <button class="k-btn" type="submit">{{ translate('save_the_decision') }}</button>
                                        </form>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                        <p class="k-beside__sum">{{ translate('lines_add_up_to') }}: <strong class="k-num">{{ CostFormat::amount($itemsTotal, $invoice->currency) }}</strong></p>
                    @endif
                </section>

                @if ($isPurchase)
                    <section class="k-newlayers" aria-label="{{ translate('stock_cost_layers_created_by_this_invoice') }}">
                        <h2>{{ translate('stock_cost_layers_created_by_this_invoice') }}</h2>
                        @if ($layers->isEmpty())
                            <p>{{ translate('no_cost_layers_until_the_invoice_is_approved') }}</p>
                        @else
                            <ul>
                                @foreach ($layers as $layer)
                                    <li><a href="{{ route('admin.operational-costs.product-costs.show', $layer->id) }}"><bdi>{{ $products[$layer->product_id] ?? '#' . $layer->product_id }}</bdi></a>
                                        <small><span>#{{ $layer->product_id }}</span> @if ($layer->variant_key !== '')<bdi>{{ $layer->variant_key }}</bdi>@endif</small>
                                        <dl>
                                            <div><dt>{{ translate('quantity') }}</dt><dd class="k-num">{{ $layer->quantity_received }}</dd></div>
                                            <div><dt>{{ translate('unit_cost') }}</dt><dd class="k-num">{{ CostFormat::amount($layer->unit_cost, $layer->currency) }}</dd></div>
                                            <div><dt>{{ translate('landed_cost_per_unit') }}</dt><dd class="k-num">{{ CostFormat::amount($layer->landed_unit_cost, $layer->currency) }}</dd></div>
                                        </dl></li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @else
                    <details class="k-pane k-unasked" @if ($unbilled->isNotEmpty() && $isApproved) open @endif>
                        <summary>{{ translate('estimates_in_the_period_that_no_line_charged') }} <span class="k-num">{{ $unbilledCount }}</span></summary>
                        <p class="k-cost-help">{{ $unbilled->isEmpty() ? translate('every_estimate_of_the_period_was_charged') : translate('unbilled_estimates_help') }}</p>
                        @if ($unbilled->isNotEmpty())
                            <ul>
                                @foreach ($unbilled as $estimate)
                                    <li><a href="{{ route('admin.operational-costs.entries.show', $estimate->id) }}">{{ $estimate->component() ? translate($estimate->component()->labelKey()) : $estimate->cost_component }}</a>
                                        <span>{{ CostLabels::of('entry_subject', $estimate->subject_type) }} #{{ $estimate->subject_id }} @if ($estimate->external_reference)<bdi>{{ $estimate->external_reference }}</bdi>@endif</span>
                                        <time datetime="{{ $estimate->period_date->toDateString() }}">{{ dateForItsReaders($estimate->period_date, 'j M Y') }}</time>
                                        <b class="k-num">{{ CostFormat::amount($estimate->amount, $estimate->currency) }}</b></li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($unbilledCount > $unbilled->count())
                            <p class="k-cost-help">{{ CostLabels::filled(translate('only_the_first_estimates_are_listed'), ['shown' => $unbilled->count(), 'total' => $unbilledCount]) }}</p>
                        @endif
                    </details>
                @endif
            </div>

            <aside class="k-weigh__side">
                <section class="k-letter" aria-label="{{ translate('the_invoice') }}">
                    <header><h2><bdi>{{ $invoice->party_name }}</bdi></h2>
                        <p><bdi>{{ $invoice->provider_code }}</bdi> <span>{{ CostLabels::of('party_type', $invoice->party_type) }}</span></p>
                        <span class="k-voucher__stamp is-{{ $invoice->status }}">{{ CostLabels::of('invoice_status', $invoice->status) }}</span></header>
                    <dl>
                        <div><dt>{{ translate('invoice_number') }}</dt><dd><bdi>{{ $invoice->invoice_number }}</bdi></dd></div>
                        <div><dt>{{ translate('Invoice_Date') }}</dt><dd>{{ dateForItsReaders($invoice->invoice_date, 'j M Y') }}</dd></div>
                        @if ($invoice->period_start && $invoice->period_end)<div><dt>{{ translate('period') }}</dt><dd><span>{{ dateForItsReaders($invoice->period_start, 'j M Y') }} –</span> <span>{{ dateForItsReaders($invoice->period_end, 'j M Y') }}</span></dd></div>@endif
                        @if ($location)<div><dt>{{ translate('location_the_goods_arrived_at') }}</dt><dd><bdi>{{ $location->name }}</bdi></dd></div>@endif
                        <div><dt>{{ translate('books_of') }}</dt><dd>@include('admin-views.operational-costs.partials._seller', ['seller' => $invoice->seller_id])</dd></div>
                        <div><dt>{{ translate('source') }}</dt><dd>{{ CostLabels::of('entry_source', $invoice->source) }}</dd></div>
                        @if ($invoice->approved_at)<div><dt>{{ translate('approved') }}</dt><dd>{{ dateForItsReaders($invoice->approved_at, 'j M Y, H:i') }}</dd></div>@endif
                    </dl>
                    <dl class="k-letter__sum">
                        @if ($invoice->subtotal !== null)<div><dt>{{ translate('subtotal') }}</dt><dd class="k-num">{{ CostFormat::amount($invoice->subtotal, $invoice->currency) }}</dd></div>@endif
                        @if ($invoice->tax_total !== null)<div><dt>{{ translate('tax_total') }}</dt><dd class="k-num">{{ CostFormat::amount($invoice->tax_total, $invoice->currency) }}</dd></div>@endif
                        <div class="is-total"><dt>{{ translate('total') }}</dt><dd class="k-num">{{ CostFormat::amount($invoice->total, $invoice->currency) }}</dd></div>
                    </dl>
                    @if ($invoice->notes)<div class="k-letter__notes"><small>{{ translate('notes') }}</small><p><bdi>{{ $invoice->notes }}</bdi></p></div>@endif
                </section>

                <x-k.pane class="k-sheeted k-entry-acts" :title="translate('what_can_be_done')">
                    @if ($canApprove)
                        <form method="POST" action="{{ route('admin.operational-costs.invoices.approve', $invoice->id) }}">@csrf
                            <p class="k-cost-help">{{ $isPurchase ? translate('approving_a_purchase_invoice_help') : translate('approving_a_service_invoice_help') }}</p>
                            <button class="k-btn k-btn--primary" type="submit" @disabled($invoice->duplicate_of_id !== null)>{{ translate('approve_invoice') }}</button>
                        </form>
                    @endif

                    @if ($isApproved && !$isPurchase)
                        <form method="POST" action="{{ route('admin.operational-costs.invoices.reconcile', $invoice->id) }}">@csrf
                            <p class="k-cost-help">{{ translate('reconcile_help') }}</p>
                            <button class="k-btn k-btn--primary" type="submit">{{ translate('reconcile_with_the_estimates') }}</button>
                        </form>
                    @endif

                    @if ($canVoid)
                        <details>
                            <summary><x-k.icon name="close" :size="16" />{{ translate('void_invoice') }}</summary>
                            <form method="POST" action="{{ route('admin.operational-costs.invoices.void', $invoice->id) }}">@csrf
                                <x-k.field :label="translate('reason_for_voiding')" for="void-reason">
                                    <input class="k-input" id="void-reason" name="reason" required maxlength="500">
                                </x-k.field>
                                <button class="k-btn k-btn--danger" type="submit">{{ translate('void_invoice') }}</button>
                            </form>
                        </details>
                    @endif

                    @if ($isApproved)
                        <p class="k-cost-help">{{ translate('an_approved_invoice_is_never_edited_or_voided_note') }}</p>
                    @endif
                </x-k.pane>
            </aside>
        </div>
    </div>
@endsection
