{{-- Provider shipments of this order (M5AZN / Torod Point). Expects $order. Renders nothing for an order no provider fulfils. --}}
@if (\App\Services\Fulfillment\FulfillmentSchema::ready())
    @php
        $aggregator = \App\Services\Fulfillment\FulfillmentAggregator::class;
        $fulfillmentSummary = app($aggregator)->summarize($order['id']);
    @endphp
    @if ($fulfillmentSummary->fulfillments->isNotEmpty())
        @php
            $canManageFulfillments = app(\App\Services\Staff\StaffModuleAccess::class)->inCountry(auth('admin')->user(), $order['storefront_country'] ?? null, ['3rd_party_setup']);
            $summaryTone = match ($fulfillmentSummary->status) {
                $aggregator::DELIVERED => 'success',
                $aggregator::ATTENTION_REQUIRED => 'danger',
                default => 'info',
            };
        @endphp
        <section class="k-order__shipments" aria-labelledby="k-shipments-title">
            <header>
                <h2 class="k-order__title" id="k-shipments-title">{{ translate('provider_fulfillments') }}</h2>
                <x-k.badge :tone="$summaryTone">{{ translate('fulfillment_summary_' . $fulfillmentSummary->status) }}</x-k.badge>
            </header>
            @if ($fulfillmentSummary->mixed)
                <p class="k-note">{{ translate('mixed_provider_order_admin_hint') }}</p>
            @endif
            @if ($fulfillmentSummary->deliveryBlockedReason && $order['order_status'] !== 'delivered')
                <p class="k-order__bad">{{ translate($fulfillmentSummary->deliveryBlockedReason) }}</p>
            @endif
            <ul>
                @foreach ($fulfillmentSummary->fulfillments as $providerFulfillment)
                    <li>
                        <div class="k-order__shipment">
                            <b dir="auto">{{ config("fulfillment.providers.{$providerFulfillment->provider}.label", $providerFulfillment->provider) }}</b>
                            <bdi class="k-num">{{ $providerFulfillment->reference }}</bdi>
                            @include('admin-views.fulfillment.partials._status-badge', ['status' => $providerFulfillment->status])
                        </div>
                        @if ($providerFulfillment->hold_reason && $providerFulfillment->status === \App\Enums\Fulfillment\FulfillmentStatus::Held)
                            <p class="k-order__bad">{{ translate($providerFulfillment->hold_reason) }}</p>
                        @endif
                        <p>
                            @foreach ($providerFulfillment->items as $fulfillmentItem)
                                <span dir="auto">{{ $fulfillmentItem->name }}</span> <span class="k-num">× {{ $fulfillmentItem->quantity }}</span>@if (!$loop->last)<br>@endif
                            @endforeach
                        </p>
                        <x-k.facts lines>
                            @if ($providerFulfillment->tracking_number)
                                <div>
                                    <dt>{{ translate('tracking_number') }}</dt>
                                    <dd dir="ltr">@if ($providerFulfillment->tracking_url)<a href="{{ $providerFulfillment->tracking_url }}" target="_blank" rel="noopener noreferrer">{{ $providerFulfillment->tracking_number }}</a>@else{{ $providerFulfillment->tracking_number }}@endif</dd>
                                </div>
                            @endif
                            @if ($providerFulfillment->payment_mode === \App\Enums\Fulfillment\PaymentMode::CashOnDelivery)
                                <div><dt>{{ translate('cash_to_collect') }}</dt><dd class="k-num">{{ app(\App\Services\Localization\AmountInWords::class)->besideItsSign(figure: amountInFigures(amount: (float) $providerFulfillment->cod_amount, decimals: $providerFulfillment->money_decimals, currencyCode: $providerFulfillment->currency), sign: (string) $providerFulfillment->currency, isSignFirst: false, gap: ' ') }}</dd></div>
                            @endif
                        </x-k.facts>
                        @if ($canManageFulfillments)
                            <a href="{{ route('admin.fulfillment-providers.fulfillments.show', $providerFulfillment->id) }}">{{ translate('view_shipment_details') }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    {{-- Who ships each parcel, once the owner's rules choose. --}}
    @if (\App\Services\Fulfillment\Decision\Rules\OwnersRules::areOn())
        <p class="k-order__shipments"><x-k.button variant="secondary" icon="truck" :href="route('admin.fulfillment-providers.who-ships.orders', $order['id'])">{{ translate('who_ships_this_order') }}</x-k.button></p>
    @endif
    {{-- The way to OTO, only where an account of it is open and nobody else sends this order. --}}
    @if (\App\Services\Fulfillment\Providers\Oto\OtoPanel::offersToSend($order['id']))
        <p class="k-order__shipments"><x-k.button variant="secondary" icon="truck" :href="route('admin.fulfillment-providers.oto.parcels.prepare', $order['id'])">{{ translate('oto_prepare_a_parcel') }}</x-k.button></p>
    @endif
@endif
