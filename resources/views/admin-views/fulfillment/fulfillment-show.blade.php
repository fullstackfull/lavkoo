@extends('layouts.admin.app')

@section('title', $fulfillment->reference)

@section('content')
    @use('App\Enums\Fulfillment\FulfillmentStatus')
    @php
        $status = $fulfillment->status;
        $accepted = $status->isAcceptedByProvider();
        $open = !$status->isTerminal();
        $action = static fn (string $name): string => route('admin.fulfillment-providers.fulfillments.action', ['id' => $fulfillment->id, 'action' => $name]);
        $country = $fulfillment->accountCountry();
        $carrier = config('fulfillment.providers.' . $fulfillment->provider . '.label', $fulfillment->provider);
        // An account that stood before shows its charge to everybody who opens this page, as it always did.
        $mayReadTheCharge = $fulfillment->accountId() < \App\Models\CarrierAccount::FIRST_NUMBER
            || app(\App\Services\Fulfillment\Centre\LogisticsRights::class)->mayReadCosts(country: $fulfillment->order?->storefront_country);
        $signs = ['created_at' => 'plus', 'submitted_at' => 'send', 'shipped_at' => 'truck', 'delivered_at' => 'check', 'cancelled_at' => 'close', 'returned_at' => 'undo', 'failed_at' => 'alert'];
    @endphp
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$fulfillment->reference" :subtitle="$carrier . (\App\Services\Storefront\StorefrontChoice::isTold(country: $country) ? ', ' . \App\Services\Storefront\StorefrontChoice::nameOf(country: $country) : '')" :back="route('admin.fulfillment-providers.fulfillments.index')">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="orders" :href="route('admin.orders.details', ['id' => $fulfillment->order_id])">{{ translate('order') }} #{{ $fulfillment->order_id }}</x-k.button>
                @if ($canLabel)
                    <form method="POST" action="{{ route('admin.fulfillment-providers.fulfillments.label', $fulfillment->id) }}">@csrf
                        <button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="barcode" :size="17" />{{ translate('download_awb') }}</button></form>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        <section class="k-pane k-night k-stage k-parcel">
            <header>
                <h2>{{ translate($status->labelKey()) }}</h2>
                @if ($fulfillment->hold_reason && $status === FulfillmentStatus::Held)<p>{{ translate($fulfillment->hold_reason) }}</p>@endif
                @if ($status === FulfillmentStatus::ReconcilePending)<p>{{ translate('outcome_unknown_explainer') }}</p>@endif
                @if ($fulfillment->last_error_message)<p class="is-bad">{{ $fulfillment->last_error_code }} {{ $fulfillment->last_error_message }}</p>@endif
                @if ($fulfillment->next_attempt_at && $status === FulfillmentStatus::RetryWait)<p>{{ translate('next_attempt') }}: {{ dateForItsReaders($fulfillment->next_attempt_at, 'j M, h:i A') }}</p>@endif
                @if ($fulfillment->isCancelBlocked())
                    <p class="is-bad" role="alert"><b>{{ translate('cancel_blocked_title') }}</b> {{ translate('cancel_blocked_help') }} {{ $fulfillment->cancel_blocked_reason }}</p>
                @elseif ($fulfillment->isCancelRequested())
                    <p role="alert">{{ translate('cancel_requested_note') }}</p>
                @elseif ($fulfillment->cancel_intent_at && $open)
                    <p role="alert">{{ translate('cancel_wanted_note') }} @if ($fulfillment->cancel_attempts > 0){{ translate('cancel_retrying_note') }}@endif</p>
                @endif
            </header>
            <div class="k-parcel__next">
                @if (in_array($status, [FulfillmentStatus::Held, FulfillmentStatus::DryRun, FulfillmentStatus::Failed], true))
                    <form method="POST" action="{{ route('admin.fulfillment-providers.fulfillments.action', ['id' => $fulfillment->id, 'action' => 'release']) }}">@csrf
                        <input type="hidden" name="mode" value="{{ $sendsForReal ? \App\Http\Controllers\Admin\Fulfillment\ProviderFulfillmentController::MODE_SEND : \App\Http\Controllers\Admin\Fulfillment\ProviderFulfillmentController::MODE_REHEARSE }}">
                        <x-k.step-up id="shipment-release" action="stock_release" />
                        <button class="k-btn k-btn--primary" type="submit" @if ($sendsForReal) data-k-sure="{{ translate('send_order_confirmation') }}" @endif><x-k.icon name="send" :size="17" />{{ translate(match (true) {
                            !$sendsForReal => 'record_dry_run_again',
                            $fulfillment->hold_reason === \App\Enums\Fulfillment\HoldReason::AWAITING_APPROVAL => 'approve_and_send',
                            default => 'release_for_dispatch',
                        }) }}</button></form>
                @endif
                @if ($accepted)
                    <form method="POST" action="{{ $action('refresh') }}">@csrf
                        <button class="k-btn k-btn--primary" type="submit"><x-k.icon name="refresh" :size="17" />{{ translate('refresh_status_from_provider') }}</button></form>
                @endif
                @if ($accepted && $open)
                    <form method="POST" action="{{ $action('cancel') }}">@csrf
                        <button class="k-btn k-btn--quiet" type="submit" data-k-sure="{{ translate('cancel_at_provider_confirmation') }}">{{ translate('cancel_at_provider') }}</button></form>
                @endif
            </div>
            @include('admin-views.fulfillment.partials._way', ['parcel' => $fulfillment])
        </section>

        <div class="k-parcel__parts">
            <div>
                <section class="k-parcel__goods">
                    <h2 class="k-title">{{ translate('items') }}</h2>
                    @if ($ownUnits->isNotEmpty())
                    <ul>@foreach ($ownUnits as $unit)<li><span></span><bdi>{{ $unit->title }}</bdi> <span class="k-num" dir="ltr">×{{ $unit->quantity }}</span></li>@endforeach</ul>
                    @elseif ($fulfillment->items->isEmpty())<p class="k-rounds__quiet">{{ translate('no_goods_are_written_on_this_parcel') }}</p>@else
                    <ul>
                        @foreach ($fulfillment->items as $item)
                            <li>
                                <span class="k-goods"><img src="{{ getStorageImages(path: $item->product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="52" height="62" loading="lazy"><b class="k-num" dir="ltr">×{{ $item->quantity }}</b></span>
                                <div><h3><bdi>{{ $item->name }}</bdi></h3><p>@if ($item->variant_key !== '')<span>{{ $item->variant_key }}</span>@endif<span>{{ translate('SKU') }}: <bdi class="k-num">{{ $item->external_sku ?? $item->sku ?? '—' }}</bdi></span><span>{{ translate('provider_product_id') }}: <bdi class="k-num">{{ $item->external_product_id ?? '—' }}</bdi></span></p></div>
                                <span class="k-num">{{ besideItsCode(written: amountInFigures(amount: (float) $item->line_total, decimals: $fulfillment->money_decimals, currencyCode: $fulfillment->currency), currencyCode: $fulfillment->currency) }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @endif
                    <dl>
                        <div><dt>{{ translate('items_total') }}</dt><dd class="k-num">{{ besideItsCode(written: amountInFigures(amount: (float) $fulfillment->items_total, decimals: $fulfillment->money_decimals, currencyCode: $fulfillment->currency), currencyCode: $fulfillment->currency) }}</dd></div>
                        <div><dt>{{ translate('shipping') }}</dt><dd class="k-num">{{ besideItsCode(written: amountInFigures(amount: (float) $fulfillment->shipping_allocation, decimals: $fulfillment->money_decimals, currencyCode: $fulfillment->currency), currencyCode: $fulfillment->currency) }}</dd></div>
                        <div class="is-all"><dt>{{ translate('total') }}</dt><dd class="k-num">{{ besideItsCode(written: amountInFigures(amount: (float) $fulfillment->total_amount, decimals: $fulfillment->money_decimals, currencyCode: $fulfillment->currency), currencyCode: $fulfillment->currency) }}</dd></div>
                    </dl>
                </section>

                @includeWhen($fulfillment->provider === \App\Services\Fulfillment\Providers\Oto\OtoAccounts::CODE, 'admin-views.fulfillment.partials._oto-parcel')
                @includeWhen(\App\Services\Fulfillment\OwnGoods\ParcelsOfOwnGoods::isFor($fulfillment->provider), 'admin-views.fulfillment.partials._own-parcel')

                @if ($status === FulfillmentStatus::DryRun && !empty($fulfillment->meta['payload_preview']))
                    <section class="k-parcel__preview">
                        <h2 class="k-title">{{ translate('request_preview') }}</h2>
                        <p>{{ translate('request_preview_help') }}</p>
                        <pre dir="ltr" tabindex="0">{{ json_encode($fulfillment->meta['payload_preview'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                        @if (!empty($fulfillment->meta['payload_hash']))
                            <small>{{ translate('request_fingerprint') }}: <bdi>{{ $fulfillment->meta['payload_hash'] }}</bdi></small>
                        @endif
                    </section>
                @endif

                <section class="k-diary">
                    <h2 class="k-title">{{ translate('its_story') }}</h2>
                    <x-k.story>
                        @foreach (\App\Services\Fulfillment\RoadOfAParcel::story(parcel: $fulfillment) as ['when' => $when, 'milestone' => $milestone, 'event' => $event])
                            @if ($event === null)
                                <x-k.moment :name="translate($milestone === 'created_at' ? 'created' : 'fulfillment_' . $milestone)" :when="dateForItsReaders($when, 'j M, h:i A')" :state="$milestone === 'failed_at' ? 'bad' : null" :icon="$signs[$milestone]" />
                                @continue
                            @endif
                            <x-k.moment :name="$event->provider_status ?? $event->event_type" :when="$when ? dateForItsReaders($when, 'j M, h:i A') : null" icon="bell">
                                @if ($event->internal_status && FulfillmentStatus::tryFrom($event->internal_status))<p class="k-diary__line"><span>{{ translate('for_us_it_means') }}: <b>{{ translate(FulfillmentStatus::from($event->internal_status)->labelKey()) }}</b></span></p>@endif
                                @if ($event->outcome_note)<p>{{ \Illuminate\Support\Str::limit($event->outcome_note, 120) }}</p>@endif
                                <details><summary>{{ translate('for_the_technician') }}</summary><dl dir="ltr">
                                    <div><dt>{{ $event->source }}</dt><dd>{{ $event->event_type }}, {{ $event->outcome }}@if ($event->internal_status) → {{ $event->internal_status }}@endif</dd></div>
                                    @if ($event->occurred_at)<div><dt>{{ translate('occurred') }}</dt><dd>{{ $event->occurred_at->format('Y-m-d H:i:s') }}</dd></div>@endif
                                </dl></details>
                            </x-k.moment>
                        @endforeach
                    </x-k.story>
                </section>
            </div>

            <aside>
                <section>
                    <h2 class="k-title">{{ translate('its_papers') }}</h2>
                    <dl class="k-harbour__facts">
                        <div><dt>{{ translate('tracking_number') }}</dt><dd class="k-num">
                            @if ($fulfillment->tracking_url)<a href="{{ $fulfillment->tracking_url }}" target="_blank" rel="noopener noreferrer">{{ $fulfillment->tracking_number ?? $fulfillment->tracking_url }}</a>
                            @else{{ $fulfillment->tracking_number ?? '—' }}@endif</dd></div>
                        <div><dt>{{ translate('provider_reference') }}</dt><dd class="k-num">{{ $fulfillment->provider_reference ?? '—' }}
                            @if ($fulfillment->provider_internal_id)<br><span>{{ $fulfillment->provider_internal_id }}</span>@endif
                            @if ($fulfillment->provider_secondary_reference)<br><span>{{ $fulfillment->provider_secondary_reference }}</span>@endif</dd></div>
                        <div><dt>{{ translate('provider_status') }}</dt><dd>{{ $fulfillment->provider_status ?? '—' }}</dd></div>
                        @if ($fulfillment->warehouse_status)<div><dt>{{ translate('warehouse_status') }}</dt><dd>{{ $fulfillment->warehouse_status }} <small>({{ translate('warehouse_status_display_only') }})</small></dd></div>@endif
                        <div><dt>{{ translate('payment') }}</dt><dd>{{ translate('payment_mode_' . $fulfillment->payment_mode->value) }}
                            @if ($fulfillment->payment_mode === \App\Enums\Fulfillment\PaymentMode::CashOnDelivery)<br>{{ translate('cash_to_collect') }}: <strong class="k-num">{{ besideItsCode(written: amountInFigures(amount: (float) $fulfillment->cod_amount, decimals: $fulfillment->money_decimals, currencyCode: $fulfillment->currency), currencyCode: $fulfillment->currency) }}</strong>@endif</dd></div>
                        @if ($fulfillment->provider_cost !== null && $mayReadTheCharge)<div><dt>{{ translate('provider_charge') }}</dt><dd class="k-num">{{ besideItsCode(written: amountInFigures(amount: (float) $fulfillment->provider_cost, decimals: $fulfillment->money_decimals, currencyCode: $fulfillment->currency), currencyCode: $fulfillment->currency) }}</dd></div>@endif
                        <div><dt>{{ translate('attempts') }}</dt><dd class="k-num">{{ $fulfillment->attempts }}@if ($fulfillment->reconcile_attempts)<br>{{ translate('reconcile_attempts') }}: {{ $fulfillment->reconcile_attempts }}@endif</dd></div>
                    </dl>
                </section>

                @php
                    $mayStartAnew = $status === FulfillmentStatus::Cancelled;
                    $mayLink = in_array($status, [FulfillmentStatus::ReconcilePending, FulfillmentStatus::Failed, FulfillmentStatus::Held, FulfillmentStatus::Pending], true);
                @endphp
                @if ($mayStartAnew || $mayLink || ($accepted && $open))
                    {{-- What a person has seen for themselves at the carrier. Each says what was checked, and the record keeps the name. --}}
                    <section class="k-parcel__hand">
                        <h2 class="k-title">{{ translate('by_hand') }}</h2>
                        <p>{{ translate('operator_actions_help') }}</p>
                        @if ($status === FulfillmentStatus::Cancelled)
                            <details open><summary>{{ translate('redispatch_as_new_shipment') }}<x-k.icon name="chevron-down" :size="17" /></summary>
                                <form method="POST" action="{{ route('admin.fulfillment-providers.fulfillments.action', ['id' => $fulfillment->id, 'action' => 'redispatch']) }}">@csrf
                                    <x-k.field :label="translate('confirm_original_cancelled_at_provider')" for="redispatch-reason" required><input class="form-control" id="redispatch-reason" name="reason" required maxlength="255"></x-k.field>
                                    <x-k.step-up id="shipment-redispatch" action="stock_release" :words="false" />
                                    <button class="k-btn k-btn--secondary" type="submit" data-k-sure="{{ translate('redispatch_confirmation') }}">{{ translate('redispatch_as_new_shipment') }}</button></form></details>
                        @endif
                        @if ($status === FulfillmentStatus::ReconcilePending)
                            <details open><summary>{{ translate('confirm_provider_has_no_such_order') }}<x-k.icon name="chevron-down" :size="17" /></summary>
                                <form method="POST" action="{{ route('admin.fulfillment-providers.fulfillments.action', ['id' => $fulfillment->id, 'action' => 'confirm-not-created']) }}">@csrf
                                    <x-k.field :label="translate('confirm_not_created_reason')" for="not-created-reason" required><input class="form-control" id="not-created-reason" name="reason" required maxlength="255" placeholder="{{ translate('what_did_you_check') }}"></x-k.field>
                                    <x-k.step-up id="shipment-not-created" action="stock_release" :words="false" />
                                    <button class="k-btn k-btn--secondary" type="submit" data-k-sure="{{ translate('resend_order_confirmation') }}">{{ translate('confirm_provider_has_no_such_order') }}</button></form></details>
                        @endif
                        @if (in_array($status, [FulfillmentStatus::ReconcilePending, FulfillmentStatus::Failed, FulfillmentStatus::Held, FulfillmentStatus::Pending], true))
                            <details><summary>{{ translate('link_existing_provider_order') }}<x-k.icon name="chevron-down" :size="17" /></summary>
                                <form method="POST" action="{{ $action('link') }}">@csrf
                                    <x-k.field :label="translate('provider_reference')" for="link-reference" required><input class="form-control" id="link-reference" name="reference" required maxlength="120"></x-k.field>
                                    <x-k.field :label="translate('tracking_number_optional')" for="link-tracking"><input class="form-control" id="link-tracking" name="tracking_number" maxlength="120"></x-k.field>
                                    <x-k.field :label="translate('what_did_you_check')" for="link-reason" required><input class="form-control" id="link-reason" name="reason" required maxlength="255"></x-k.field>
                                    <button class="k-btn k-btn--secondary" type="submit">{{ translate('link_provider_order') }}</button></form></details>
                        @endif
                        @if ($accepted && $open)
                            @foreach (['mark-delivered' => 'mark_delivered_by_hand', 'mark-cancelled' => 'mark_cancelled_by_hand'] as $name => $label)
                                <details><summary>{{ translate($label) }}<x-k.icon name="chevron-down" :size="17" /></summary>
                                    <form method="POST" action="{{ $action($name) }}">@csrf
                                        <x-k.field :label="translate('reason_recorded_in_audit_log')" for="reason-{{ $name }}" required><input class="form-control" id="reason-{{ $name }}" name="reason" required maxlength="255"></x-k.field>
                                        <button class="k-btn k-btn--secondary" type="submit" data-k-sure="{{ asked(translate('are_you_sure')) }}">{{ translate($label) }}</button></form></details>
                            @endforeach
                        @endif
                    </section>
                @endif

                <section class="k-diary">
                    <h2 class="k-title">{{ translate('what_was_said_between_us') }}</h2>
                    @if ($logs->isEmpty())
                        <p class="k-rounds__quiet">{{ translate('no_api_calls_yet') }}</p>
                    @else
                        <x-k.story>@foreach ($logs as $log)@include('admin-views.fulfillment.partials._call')@endforeach</x-k.story>
                    @endif
                </section>
            </aside>
        </div>
    </div>
@endsection
