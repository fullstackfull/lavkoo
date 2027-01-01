@extends('layouts.admin.app')

@section('title', translate('Fulfillment_Providers'))

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Fulfillment_Providers')" :subtitle="translate('fulfillment_providers_subtitle')">
            <x-slot:actions>
                @if ($whoShipsIsReady)
                    <x-k.button variant="primary" :href="route('admin.fulfillment-providers.who-ships.index')">{{ translate('who_ships_for_whom') }}</x-k.button>
                @endif
                @if (\App\Models\StockPlaceRule::isReady() && !app(\App\Services\Staff\StaffCountryScope::class)->restricts())
                    <x-k.button variant="secondary" icon="catalog" :href="route('admin.fulfillment-providers.where-goods-stand')">{{ translate('where_goods_stand') }}</x-k.button>
                @endif
                @if ($systemChecks !== null)
                    <x-k.button variant="secondary" icon="history" :href="route('admin.fulfillment-providers.logs')">{{ translate('what_was_said_between_us') }}</x-k.button>
                @endif
                <x-k.button :variant="$whoShipsIsReady ? 'secondary' : 'primary'" icon="truck" :href="route('admin.fulfillment-providers.fulfillments.index')">{{ translate('all_provider_fulfillments') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.fulfillment.partials._integration-mode')

        @if ($systemChecks !== null)
            @php $attention = collect($systemChecks)->filter(fn ($check) => $check->status !== 'pass'); @endphp
            {{-- What the machine itself lacks. All in order is one quiet line. --}}
            <section class="k-can k-can--checks {{ $attention->isEmpty() ? 'is-on' : '' }}">
                <x-k.icon :name="$attention->isEmpty() ? 'check-circle' : 'alert'" :size="19" />
                <div>
                    <h2>{{ translate('system_checks') }}</h2>
                    @if ($attention->isEmpty())
                        <small>{{ translate('system_checks_all_passed') }}</small>
                    @else
                        <ul>
                            @foreach ($attention as $check)
                                <li><x-k.badge :tone="$check->status === 'fail' ? 'danger' : 'warning'">{{ translate('check_status_' . $check->status) }}</x-k.badge><span><strong>{{ $check->name }}</strong>: {{ $check->detail }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        @endif

        <div class="k-harbour">
            @foreach ($cards as $card)
                @php
                    $missing = $card['readiness']->missing !== [];
                    $works = $card['enabled'] && ! $missing;
                    $dispatch = match (true) {
                        $card['dryRun'] => 'dispatch_dry_run', $card['writesBlocked'] => 'dispatch_blocked_read_only',
                        ! $card['autoDispatch'] => 'dispatch_manual_approval', default => 'dispatch_live',
                    };
                    $itsParcels = static fn (?string $status = null): string => $card['page']->url('admin.fulfillment-providers.fulfillments.index', array_filter(['provider' => $card['code']->value, 'status' => $status]));
                @endphp
                <article @class(['k-harbour__one', 'is-joined' => $works])>
                    <header>
                        @include('admin-views.fulfillment.partials._rings', ['joined' => $works])
                        <h2><bdi>{{ $card['label'] }}</bdi></h2>
                        <p>{{ translate('provider_role_' . $card['role']) }}</p>
                        <p class="k-harbour__state"><b>{{ $card['enabled'] ? translate('enabled') : translate('Disabled') }}</b><span>@if (!$card['dispatchEnabled']){{ translate('dispatch_off') }}@else{{ translate($dispatch) }}@endif</span></p>
                    </header>
                    @if ($missing)
                        <a class="k-harbour__first" href="{{ $card['page']->url('admin.fulfillment-providers.show', [$card['slug']]) }}">
                            <span><b>{{ translate('the_first_step') }}</b>{{ translate('write_down') }}: {{ sideBySide(collect($card['readiness']->missing)->map(fn ($key) => translate('setting_' . $key))->all()) }}</span><x-k.icon name="arrow-end" :size="19" :directional="true" />
                        </a>
                    @endif
                    @if ($card['lastError'])
                        <p class="k-harbour__wrong" role="alert"><x-k.icon name="alert" :size="18" /><span><b>{{ translate('last_api_error') }}: {{ translate('capability_' . $card['lastError']->capability) }}, {{ $card['lastError']->last_failure_at?->diffForHumans() }}</b><span>{{ $card['lastError']->last_error }}</span></span></p>
                    @endif
                    <nav class="k-harbour__parcels" aria-label="{{ translate('provider_fulfillments') }}">
                        <a href="{{ $itsParcels() }}"><b class="k-num">{{ $card['open'] }}</b>{{ translate('on_the_road') }}</a>
                        <a @class(['is-soon' => $card['held'] > 0]) href="{{ $card['page']->url('admin.fulfillment-providers.fulfillments.index', ['provider' => $card['code']->value, 'status' => 'held']) }}"><b class="k-num">{{ $card['held'] }}</b>{{ translate('held') }}</a>
                        <a @class(['is-soon' => $card['unknown'] > 0]) href="{{ $itsParcels('reconcile_pending') }}"><b class="k-num">{{ $card['unknown'] }}</b>{{ translate('outcome_unknown') }}</a>
                        <a @class(['is-bad' => $card['failed'] > 0]) href="{{ $itsParcels('failed') }}"><b class="k-num">{{ $card['failed'] }}</b>{{ translate('failed') }}</a>
                    </nav>
                    @include('admin-views.fulfillment.partials._abilities', ['readiness' => $card['readiness']])
                    <dl class="k-harbour__facts">
                        <div><dt>{{ translate('base_url') }}</dt><dd dir="ltr">{{ $card['baseUrl'] }}</dd></div>
                        @if ($card['companyId'] !== '')<div><dt>{{ translate('company_id') }}</dt><dd class="k-num">{{ $card['companyId'] }}</dd></div>@endif
                        @if ($card['goLiveAt'])<div><dt>{{ translate('live_since') }}</dt><dd>{{ $card['goLiveAt'] }}</dd></div>@endif
                        <div><dt>{{ translate('webhook') }}</dt><dd>{{ $card['webhookConfigured'] ? translate('secret_configured') : translate('Not_Configured') }}</dd></div>
                        @forelse ($card['states'] as $state)
                            <div><dt>{{ translate('capability_' . $state->capability) }}</dt><dd>
                                {{ translate('last_success') }}: {{ $state->last_success_at?->diffForHumans() ?? '—' }}
                                @if ($state->last_received_at)<br>{{ translate('last_received') }}: {{ $state->last_received_at->diffForHumans() }}@endif
                                @if ($state->last_reconciled_at)<br>{{ translate('last_reconciled') }}: {{ $state->last_reconciled_at->diffForHumans() }}@endif
                            </dd></div>
                        @empty
                            <div><dt>{{ translate('synchronisation_health') }}</dt><dd>{{ translate('nothing_has_run_yet') }}</dd></div>
                        @endforelse
                    </dl>
                    <footer>
                        <x-k.button :variant="$missing ? 'primary' : 'secondary'" icon="settings" :href="$card['page']->url('admin.fulfillment-providers.show', [$card['slug']])">{{ translate('settings') }}</x-k.button>
                        @if ($card['code'] === \App\Enums\Fulfillment\ProviderCode::M5azn)
                            <x-k.button variant="secondary" icon="catalog" :href="$card['page']->url('admin.fulfillment-providers.m5azn.products')">{{ translate('imported_products') }}</x-k.button>
                        @else
                            <x-k.button variant="secondary" icon="link" :href="$card['page']->url('admin.fulfillment-providers.torod.matching')">{{ translate('product_matching') }}</x-k.button>
                        @endif
                    </footer>
                </article>
            @endforeach
            @if ($oto !== null)
                <article @class(['k-harbour__one', 'is-joined' => $oto['enabled'] > 0])>
                    <header>
                        @include('admin-views.fulfillment.partials._rings', ['joined' => $oto['enabled'] > 0])
                        <h2><bdi>OTO</bdi></h2>
                        <p>{{ translate('provider_role_shipping_platform') }}</p>
                        <p class="k-harbour__state"><b>{{ translate($oto['enabled'] > 0 ? 'enabled' : 'Disabled') }}</b><span>{{ translate('oto_accounts') }}: <span class="k-num">{{ $oto['accounts'] }}</span></span></p>
                    </header>
                    <footer><x-k.button variant="secondary" icon="settings" :href="route('admin.fulfillment-providers.oto.index')">{{ translate('settings') }}</x-k.button></footer>
                </article>
            @endif
        </div>
    </div>
@endsection
