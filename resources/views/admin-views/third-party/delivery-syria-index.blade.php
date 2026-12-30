@extends('layouts.admin.app')

@section('title', translate('delivery_syria'))

@php
    $lastSynced = $rates->max('synced_at');
    $isReady = $enabled && $hasSecret;
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('delivery_syria')">
            <x-slot:actions>
                <form action="{{ config('app.mode') != 'demo' ? route('admin.third-party.delivery-syria.verify-sync') : 'javascript:' }}" method="POST">
                    @csrf
                    <button type="{{ config('app.mode') != 'demo' ? 'submit' : 'button' }}" class="k-btn k-btn--secondary {{ config('app.mode') != 'demo' ? '' : 'call-demo-alert' }}"><x-k.icon name="refresh" :size="16" />{{ translate('verify_and_sync') }}</button>
                </form>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.third-party._third-party-others-menu')

        <form id="delivery-settings-form" action="{{ config('app.mode') != 'demo' ? route('admin.third-party.delivery-syria') : 'javascript:' }}" method="POST" data-k-bench>
            @csrf
            <section class="k-pane k-night k-stage k-courier" aria-labelledby="k-courier-name">
                <div class="k-courier__said">
                    <h2 id="k-courier-name">{{ $isReady ? translate('the_courier_is_on_the_road') : ($enabled ? translate('the_courier_has_no_key') : translate('the_courier_stands_still')) }}</h2>
                    <p>{{ translate('when_enabled_orders_can_be_dispatched_to_delivery_syria_and_status_updates_are_received') }}.</p>
                    <label class="k-courier__switch" for="delivery-syria-status">
                        <span class="switcher"><input class="switcher_input" type="checkbox" value="1" name="status" id="delivery-syria-status" {{ $enabled ? 'checked' : '' }}><span class="switcher_control"></span></span>
                        {{ translate('send_parcels_with_this_courier') }}
                    </label>
                </div>
                <div @class(['k-courier__road', 'is-still' => ! $isReady])>
                    <div class="k-courier__stop"><x-k.icon name="warehouse" :size="20" /><b data-k-mirror="pickup_address" data-k-empty="{{ translate('pickup_address') }}">{{ $pickupAddress }}</b><small dir="ltr" data-k-mirror="pickup_phone" data-k-empty="{{ translate('pickup_phone') }}">{{ $pickupPhone }}</small></div>
                    <div class="k-courier__van"><x-k.scene :name="$isReady ? 'van_drive' : 'van'" :height="118" /><span class="k-courier__plate" dir="ltr">DELIVERY SYRIA</span></div>
                    <div class="k-courier__stop"><x-k.icon name="pin" :size="20" /><b>{{ translate('governorates') }}: <span class="k-num">{{ $rates->count() }}</span></b><small>{{ $lastSynced ? translate('synced_at') . ': ' . dateForItsReaders($lastSynced, 'j M Y') : translate('no_rates_synced_yet') }}</small></div>
                </div>
            </section>

            <div class="k-sheet">
                <x-k.part :title="translate('credentials')" :lead="translate('your_secrets_are_stored_encrypted_leave_a_field_blank_to_keep_the_current_value') . '. ' . translate('delivery_syria_is_an_optional_shipping_company') . '. ' . translate('paste_the_secret_from_your_delivery_syria_account_then_enable_and_verify_to_connect') . '.'">
                    <x-k.line :label="translate('delivery_syria_secret') . ' (' . translate('outbound_bearer') . ')'" for="ds-secret_token" :hint="$hasSecret ? translate('a_secret_is_kept_leave_the_field_empty_to_keep_it') : translate('no_key_yet')">
                        <input type="password" id="ds-secret_token" class="form-control" dir="ltr" name="secret_token" autocomplete="new-password" placeholder="{{ $hasSecret ? '••••••••' : 'sk_…' }}">
                    </x-k.line>
                    <x-k.line :label="translate('webhook_token') . ' (' . translate('inbound_bearer') . ')'" for="ds-webhook_token" :hint="$hasWebhookToken ? translate('a_secret_is_kept_leave_the_field_empty_to_keep_it') : translate('no_key_yet')">
                        <input type="password" id="ds-webhook_token" class="form-control" dir="ltr" name="webhook_token" autocomplete="new-password" placeholder="{{ $hasWebhookToken ? '••••••••' : translate('token_delivery_syria_will_send_us') }}">
                    </x-k.line>
                </x-k.part>
                <x-k.part :title="translate('where_the_courier_picks_up')">
                    <div class="k-fields">
                        <x-k.field :label="translate('pickup_address')" for="ds-pickup_address"><input type="text" id="ds-pickup_address" class="form-control" name="pickup_address" value="{{ $pickupAddress }}"></x-k.field>
                        <x-k.field :label="translate('pickup_phone')" for="ds-pickup_phone"><input type="text" id="ds-pickup_phone" class="form-control" name="pickup_phone" value="{{ $pickupPhone }}" dir="ltr"></x-k.field>
                        <x-k.field :label="translate('pickup_latitude')" for="ds-pickup_lat"><input type="text" id="ds-pickup_lat" class="form-control" name="pickup_lat" value="{{ $pickupLat }}" dir="ltr"></x-k.field>
                        <x-k.field :label="translate('pickup_longitude')" for="ds-pickup_long"><input type="text" id="ds-pickup_long" class="form-control" name="pickup_long" value="{{ $pickupLong }}" dir="ltr"></x-k.field>
                    </div>
                </x-k.part>
                <x-k.part :title="translate('when_a_parcel_leaves')" :lead="translate('a_cash_on_delivery_order_leaves_at_once_the_courier_collects_only_what_the_customer_still_owes')">
                    <x-k.line :label="translate('send_the_parcel_before_its_transfer_is_confirmed')" for="ds-before-payment" :hint="translate('off_means_the_parcel_waits_until_you_confirm_the_payment_on_the_order_on_means_it_leaves_and_nothing_is_collected_at_the_door')">
                        <label class="switcher"><input class="switcher_input" type="checkbox" value="1" name="send_before_payment_is_confirmed" id="ds-before-payment" {{ $sendsBeforePayment ? 'checked' : '' }}><span class="switcher_control"></span></label>
                    </x-k.line>
                </x-k.part>
                <x-k.part :title="translate('connection_and_parcel_defaults')" :lead="translate('these_defaults_are_used_when_creating_a_parcel')">
                    <div class="k-fields">
                        <x-k.field class="k-field--wide" :label="translate('base_url')" for="ds-base_url"><input type="text" id="ds-base_url" class="form-control" name="base_url" value="{{ $baseUrl }}" dir="ltr"></x-k.field>
                        <x-k.field :label="translate('the_name_the_courier_gave_your_shop')" for="ds-platform" :hint="translate('it_goes_with_every_parcel_so_that_the_courier_knows_it_is_yours_ask_the_courier_for_it')"><input type="text" id="ds-platform" class="form-control" name="platform" value="{{ $platform }}" dir="ltr" @required($enabled)></x-k.field>
                        <x-k.field :label="translate('hub_id')" for="ds-hub_id"><input type="text" id="ds-hub_id" class="form-control" name="hub_id" value="{{ $hubId }}" dir="ltr"></x-k.field>
                        <x-k.field :label="translate('delivery_type_id')" for="ds-delivery_type_id"><input type="text" id="ds-delivery_type_id" class="form-control" name="delivery_type_id" value="{{ $deliveryTypeId }}" dir="ltr"></x-k.field>
                        <x-k.field :label="translate('packaging_id')" for="ds-packaging_id"><input type="text" id="ds-packaging_id" class="form-control" name="packaging_id" value="{{ $packagingId }}" dir="ltr"></x-k.field>
                    </div>
                </x-k.part>
                <x-k.step-up id="delivery-syria" action="credential_change" />
                <x-k.save>
                    <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button type="{{ config('app.mode') != 'demo' ? 'submit' : 'button' }}" class="k-btn k-btn--primary {{ config('app.mode') != 'demo' ? '' : 'call-demo-alert' }}">{{ translate('save') }}</button>
                </x-k.save>
            </div>
        </form>

        @if ($parcelsThatDidNotGo->isNotEmpty())
            <section class="k-part" aria-labelledby="k-stuck-name">
                <header class="k-part__head"><h2 class="k-part__title" id="k-stuck-name">{{ translate('parcels_that_did_not_reach_the_courier') }}</h2><p class="k-part__lead">{{ translate('open_the_order_to_send_its_parcel_again') }}</p></header>
                <ul class="k-signs">
                    @foreach ($parcelsThatDidNotGo as $parcel)
                        <li><b><a href="{{ route('admin.orders.details', ['id' => $parcel->order_id]) }}">{{ translate('order') }} <span class="k-num" dir="ltr">#{{ $parcel->order_id }}</span></a></b><small>{{ $parcel->wordOfItsState() }}</small><span dir="auto">{{ $parcel->last_error }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($parcelsWithoutANumber->isNotEmpty())
            <section class="k-part" aria-labelledby="k-nameless-name">
                <header class="k-part__head"><h2 class="k-part__title" id="k-nameless-name">{{ translate('parcels_the_courier_has_whose_number_is_missing') }}</h2><p class="k-part__lead">{{ translate('the_shop_looks_for_the_number_at_the_courier_for_two_days_you_can_also_write_it_on_the_page_of_the_order') }}</p></header>
                <ul class="k-signs">
                    @foreach ($parcelsWithoutANumber as $parcel)
                        <li><b><a href="{{ route('admin.orders.details', ['id' => $parcel->order_id]) }}">{{ translate('order') }} <span class="k-num" dir="ltr">#{{ $parcel->order_id }}</span></a></b></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="k-part k-courier-calls" aria-labelledby="k-calls-name">
            <header class="k-part__head"><h2 class="k-part__title" id="k-calls-name">{{ translate('inbound_status_webhook') }}</h2><p class="k-part__lead">{{ translate('give_this_endpoint_and_the_webhook_token_to_delivery_syria_so_it_can_push_status_updates') }}.</p></header>
            <div class="k-copy"><span class="k-copy__name">{{ translate('endpoint') }}: POST</span><code id="ds-endpoint" dir="ltr">{{ $webhookUrl }}</code><button type="button" class="k-btn k-btn--secondary k-btn--sm copy-to-clipboard" data-id="#ds-endpoint"><x-k.icon name="copy" :size="15" />{{ translate('copy') }}</button></div>
            <div class="k-copy"><span class="k-copy__name">{{ translate('required_header') }}</span><code id="ds-header" dir="ltr">X-Platform: {{ $inboundPlatform }}</code><button type="button" class="k-btn k-btn--secondary k-btn--sm copy-to-clipboard" data-id="#ds-header"><x-k.icon name="copy" :size="15" />{{ translate('copy') }}</button></div>
        </section>

        <section class="k-part" aria-labelledby="k-signs-name">
            <header class="k-part__head"><h2 class="k-part__title" id="k-signs-name">{{ translate('governorate_rates') }}</h2><p class="k-part__lead">{{ translate('per_kg_price_synced_from_delivery_syria') }}.</p></header>
            @if ($rates->isEmpty())
                <x-k.empty scene="van" :title="translate('no_rates_synced_yet')" :text="translate('press_verify_and_sync_when_the_key_is_saved_and_the_prices_of_all_governorates_come_in')" />
            @else
                <ul class="k-signs">
                    @foreach ($rates as $rate)
                        <li title="{{ translate('synced_at') }}: {{ $rate->synced_at }}"><b>{{ $rate->governorate }}</b><small dir="ltr">{{ $rate->code }}</small><span>{{ amountWithoutCode(amount: $rate->base_cost, currencyCode: 'SYP') }}</span></li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
@endsection
