@extends('layouts.admin.app')

@section('title', $card['label'] . ', ' . translate('Fulfillment_Providers'))

@php
    $isM5azn = $code === \App\Enums\Fulfillment\ProviderCode::M5azn;
    $secretField = static fn (string $name): string => ($secrets[$name] ?? false) ? '•••••••• (' . translate('configured') . ')' : '';
    $missing = $card['readiness']->missing;
    $works = $card['enabled'] && $missing === [];
    $gaps = collect($card['documented'])->filter(fn ($documented) => $documented === false)->keys();
@endphp

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid k-dock">
        <x-k.page-header :title="$card['label']" :subtitle="translate('provider_role_' . $card['role'])" :back="route('admin.fulfillment-providers.index')">
            <x-slot:actions>
                @if ($isM5azn)
                    <x-k.button variant="secondary" icon="catalog" :href="$page->url('admin.fulfillment-providers.m5azn.products')">{{ translate('imported_products') }}</x-k.button>
                @else
                    <x-k.button variant="secondary" icon="link" :href="$page->url('admin.fulfillment-providers.torod.matching')">{{ translate('product_matching') }}</x-k.button>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.fulfillment.partials._integration-mode')
        @include('admin-views.fulfillment.partials._account-choice', ['route' => 'admin.fulfillment-providers.show', 'parameters' => [$card['slug']]])

        {{-- Where the link stands, and what can be asked of the carrier now. --}}
        <section class="k-pane k-night k-stage k-dock__stands">
            @include('admin-views.fulfillment.partials._rings', ['joined' => $works])
            <div>
                @if ($yetToBeOpened)
                    <h2>{{ translate('this_market_has_no_account_here_yet') }}</h2>
                    <p>{{ translate('provider_account_not_opened_yet_help') }}</p>
                @else
                    <h2>{{ translate($works ? 'it_is_linked' : ($missing !== [] ? 'a_step_is_missing' : 'it_is_ready_and_switched_off')) }}</h2>
                    @if (count($accountChoices) > 1)
                        <p>{{ $page->isPlatformWide() ? translate('this_is_the_shared_account_every_market_without_one_of_its_own_uses') : translate('this_market_has_an_account_of_its_own') }}</p>
                    @endif
                @endif
                @if ($card['readiness']->missing !== [])
                    <p><b>{{ translate('missing_configuration') }}:</b> {{ sideBySide(collect($card['readiness']->missing)->map(fn ($key) => translate('setting_' . $key))->all()) }}</p>
                @endif
            </div>
            <div class="k-dock__do">
                <form method="POST" action="{{ $page->url('admin.fulfillment-providers.test', [$card['slug']]) }}">@csrf
                    <button class="k-btn k-btn--primary" type="submit"><x-k.icon name="pulse" :size="17" />{{ translate('test_connection') }}</button>
                </form>
                <form method="POST" action="{{ $page->url('admin.fulfillment-providers.sync', [$card['slug'], 'products']) }}">@csrf
                    <button class="k-btn k-btn--quiet" type="submit">{{ translate($isM5azn ? 'sync_products_now' : 'sync_warehouse_products_now') }}</button>
                </form>
                <form method="POST" action="{{ $page->url('admin.fulfillment-providers.sync', [$card['slug'], 'inventory']) }}">@csrf
                    <button class="k-btn k-btn--quiet" type="submit">{{ translate('sync_stock_now') }}</button>
                </form>
                @unless ($isM5azn)
                    <form method="POST" action="{{ $page->url('admin.fulfillment-providers.sync', [$card['slug'], 'cities']) }}">@csrf
                        <button class="k-btn k-btn--quiet" type="submit">{{ translate('sync_cities_now') }}</button>
                    </form>
                @endunless
            </div>
        </section>

        @if ($errors->any())
            <div class="k-harbour__wrong" role="alert"><x-k.icon name="alert" :size="18" /><span>@foreach ($errors->all() as $error)<b>{{ $error }}</b>@endforeach</span></div>
        @endif

        <x-k.bench>
            <form method="POST" action="{{ $page->url('admin.fulfillment-providers.update', [$card['slug']]) }}" autocomplete="off" class="k-pane k-sheet">
                @csrf
                @foreach (['enabled' => $config->enabled, 'dispatch_enabled' => $config->bool('dispatch_enabled'), 'dry_run' => $config->bool('dry_run', true), 'auto_dispatch' => $config->bool('auto_dispatch')] + ($isM5azn ? [] : ['inventory_sync_enabled' => $config->bool('inventory_sync_enabled')]) as $switch => $loaded)
                    <input type="hidden" name="loaded_{{ $switch }}" value="{{ $loaded ? 1 : 0 }}">
                @endforeach
                <x-k.part :title="translate('connection')">
                    <x-k.line :label="translate('integration_enabled')" for="enabled" :hint="translate('integration_enabled_help')" kind="switch"><input class="k-switch" type="checkbox" role="switch" id="enabled" name="enabled" value="1" @checked(old('_token') ? old('enabled') : $config->enabled)></x-k.line>
                    <x-k.line :label="translate($isM5azn ? 'base_url' : 'fulfillment_api_base_url')" for="base_url"><input class="form-control" type="url" dir="ltr" id="base_url" name="base_url" value="{{ old('base_url', $config->baseUrl) }}"></x-k.line>
                </x-k.part>
                @if ($isM5azn)
                    @include('admin-views.fulfillment.partials._m5azn-fields')
                @else
                    @include('admin-views.fulfillment.partials._torod-fields')
                @endif

                <x-k.part :title="translate('dispatch_controls')" :lead="translate('dispatch_controls_help')">
                    <x-k.line :label="translate('send_orders_to_provider')" for="dispatch_enabled" kind="switch"><input type="hidden" name="dispatch_enabled" value="0"><input class="k-switch" type="checkbox" role="switch" id="dispatch_enabled" name="dispatch_enabled" value="1" @checked(old('dispatch_enabled', $config->bool('dispatch_enabled')))></x-k.line>
                    <x-k.line :label="translate('dry_run_mode')" for="dry_run" :hint="translate('dry_run_help')" kind="switch"><input type="hidden" name="dry_run" value="0"><input class="k-switch" type="checkbox" role="switch" id="dry_run" name="dry_run" value="1" @checked(old('dry_run', $config->bool('dry_run', true)))></x-k.line>
                    <x-k.line :label="translate('send_automatically')" for="auto_dispatch" :hint="translate('send_automatically_help')" kind="switch"><input type="hidden" name="auto_dispatch" value="0"><input class="k-switch" type="checkbox" role="switch" id="auto_dispatch" name="auto_dispatch" value="1" @checked(old('auto_dispatch', $config->bool('auto_dispatch')))></x-k.line>
                    @include('admin-views.fulfillment.partials._go-live')
                    <x-k.line :label="translate('dispatch_when_order_status_is')" :hint="translate('dispatch_statuses_help')">
                        <div class="k-dock__ticks">
                            @foreach ($statuses as $orderStatus)
                                <label><input class="form-check-input" type="checkbox" name="dispatch_order_statuses[]" value="{{ $orderStatus }}" @checked(in_array($orderStatus, $config->list('dispatch_order_statuses'), true))>{{ translate($orderStatus) }}</label>
                            @endforeach
                        </div>
                    </x-k.line>
                    <x-k.line :label="translate('cash_on_delivery_supported')" for="cod_supported" kind="switch"><input type="hidden" name="cod_supported" value="0"><input class="k-switch" type="checkbox" role="switch" id="cod_supported" name="cod_supported" value="1" @checked(old('cod_supported', $config->bool('cod_supported', true)))></x-k.line>
                    <x-k.line :label="translate('cod_settlement_verified')" for="cod_verified" :hint="translate('cod_settlement_verified_help')" kind="switch"><input type="hidden" name="cod_verified" value="0"><input class="k-switch" type="checkbox" role="switch" id="cod_verified" name="cod_verified" value="1" @checked(old('cod_verified', $config->bool('cod_verified')))></x-k.line>
                    @if ($settlementCurrencies !== [])
                        <x-k.line :label="translate('currencies_this_account_settles_in')" :hint="translate('currencies_this_account_settles_in_help')">
                            <input type="hidden" name="settlement_currencies[]" value="">
                            <div class="k-dock__ticks">
                                @foreach ($settlementCurrencies as $settlementCurrency)
                                    <label><input class="form-check-input" type="checkbox" name="settlement_currencies[]" value="{{ $settlementCurrency }}" @checked(in_array($settlementCurrency, $config->list('settlement_currencies'), true))>{{ $settlementCurrency }}</label>
                                @endforeach
                            </div>
                        </x-k.line>
                    @endif
                    <x-k.line :label="translate('tracking_url_template')" for="tracking_url_template" :hint="translate('tracking_url_template_help')"><input class="form-control" type="url" dir="ltr" id="tracking_url_template" name="tracking_url_template" value="{{ old('tracking_url_template', $config->string('tracking_url_template')) }}" placeholder="https://…/track?code={tracking}"></x-k.line>
                </x-k.part>

                <x-k.step-up id="fulfillment-provider" action="credential_change" />
                <x-k.save><button class="btn btn-primary" type="submit">{{ translate('save_settings') }}</button></x-k.save>
            </form>

            <x-slot:side>
                <section class="k-dock__beside">
                    <h2 class="k-title">{{ translate('capabilities') }}</h2>
                    @include('admin-views.fulfillment.partials._abilities', ['readiness' => $card['readiness']])
                    @if ($gaps->isNotEmpty())
                        <details><summary>{{ translate('not_provided_by_the_official_documentation') }}<span class="k-num">{{ $gaps->count() }}</span></summary>
                            <ul>@foreach ($gaps as $gap)<li>{{ translate('doc_gap_' . $gap) }}</li>@endforeach</ul></details>
                    @endif
                </section>
            </x-slot:side>
        </x-k.bench>

        {{-- What is asked of the carrier itself and written down as a proof; none of it belongs to the form above. --}}
        <div class="k-dock__proofs">
            <h2>{{ translate('proofs_from_the_carrier') }}</h2>
            @include('admin-views.fulfillment.partials._live-verification')

            @if (!$isM5azn && !$yetToBeOpened)
                <details class="k-pane k-dock__proof" @if ($revealedSecret) open @endif>
                    <summary><x-k.icon name="bell" :size="20" /><span><b>{{ translate('webhooks') }}</b><small>{{ translate($webhookUrls === [] ? 'no_webhook_secret_yet' : 'its_addresses_are_ready') }}</small></span><x-k.icon name="chevron-down" :size="18" /></summary>
                    <p>{{ translate('torod_webhooks_help') }}</p>
                    @if ($revealedSecret)
                        <p class="k-dock__promise" role="status"><b>{{ translate('webhook_secret_shown_once') }}</b></p>
                    @endif
                    @foreach ($webhookUrls as $type => $url)
                        <x-k.field :label="translate('webhook_' . $type)" :for="'webhook-' . $type"><input class="form-control" type="text" dir="ltr" id="webhook-{{ $type }}" readonly value="{{ $url }}" onfocus="this.select()"></x-k.field>
                    @endforeach
                    <form method="POST" action="{{ $page->url('admin.fulfillment-providers.rotate-secret', [$card['slug']]) }}">
                        @csrf
                        <x-k.step-up id="fulfillment-webhook-secret" action="credential_change" />
                        <button class="k-btn k-btn--secondary" type="submit" data-k-sure="{{ translate('rotate_webhook_secret_confirm') }}">{{ translate($webhookUrls === [] ? 'generate_webhook_secret' : 'rotate_webhook_secret') }}</button>
                    </form>
                </details>
            @endif

            @unless ($yetToBeOpened)
                <section id="field-maps">
                    <h3 class="k-title">{{ translate('field_maps') }}</h3>
                    <p class="k-rounds__quiet">{{ translate('field_maps_help') }}</p>
                    @foreach ($maps as $capability => $map)
                        @include('admin-views.fulfillment.partials._field-map', ['capability' => $capability, 'map' => $map])
                    @endforeach
                </section>
            @endunless

            @if ($invoiceRoundTrip && !$yetToBeOpened)
                @include('admin-views.fulfillment.partials._invoice-round-trip')
            @endif
        </div>

        <section class="k-diary">
            <h2 class="k-title">{{ translate('recent_api_calls') }}</h2>
            @if ($recentLogs->isEmpty())
                <p class="k-rounds__quiet">{{ translate('no_api_calls_yet') }}</p>
            @else
                <x-k.story>@foreach ($recentLogs as $log)@include('admin-views.fulfillment.partials._call')@endforeach</x-k.story>
            @endif
        </section>
    </div>
@endsection
