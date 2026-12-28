{{-- One account on the hub: a berth on the line that comes from the shop, with the ring of its steps and what waits on it; who sends its orders and what was read last are folded under it. Expects $card (HubSummary::cards()) and $labels. --}}
@use('App\Enums\SalesChannels\IntegrationCapability')
@use('App\Services\Storefront\StorefrontChoice')
@php
    $account = $card['account'];
    $writeState = $card['writeState'];
    $states = $card['states'];
    $modes = $card['modes'];
    $mark = static fn (array $query): string => route('admin.sales-channels.orders.index', ['account' => $account->id] + $query);
    $waits = [
        [translate('unlinked_listings'), $card['unlinkedListings'], route('admin.sales-channels.products.index', ['account' => $account->id, 'unlinked' => 1])],
        [translate('orders_needing_review'), $card['ordersNeedingReview'], $mark(['review' => 1])],
        [translate('orders_held_for_a_person'), $card['ordersHeld'], $mark(['policy' => 'manual_review'])],
    ];
    $whoSends = [
        ['is-ours', translate('orders_fulfilled_by_the_merchant'), $modes['merchant'], $mark([])],
        ['is-theirs', translate('orders_fulfilled_by_the_channel'), $modes['channel'], $mark(['mode' => 'fba'])],
        ['is-unsaid', translate('orders_with_unknown_fulfilment'), $modes['unknown'], $mark(['mode' => 'unknown'])],
    ];
    $connectionTone = $account->connectionStatus()->isUsable() ? 'success' : ($account->connection_status === 'untested' ? 'neutral' : 'danger');
@endphp
<article @class(['k-berth', 'is-on' => $account->enabled])>
    <header>
        @include('admin-views.sales-channels.partials._ring', ['held' => count($card['capabilities']), 'steps' => count(IntegrationCapability::cases()), 'market' => $account->market])
        <div>
            <h2><a href="{{ route('admin.sales-channels.accounts.show', $account) }}" dir="auto">{{ $account->name }}</a></h2>
            <ul>
                <li>{{ translate($account->channelCode()?->labelKey() ?? 'channel') }}</li>
                @if ($account->market)<li>{{ StorefrontChoice::nameOf(country: $account->market) }}</li>@endif
                <li>{{ $labels->environment($account->environment) }}</li>
                <li>{{ translate('seller') }}: {{ $account->seller_id === 0 ? translate('platform') : '#' . $account->seller_id }}</li>
            </ul>
        </div>
        <div class="k-berth__state">
            <x-k.badge :tone="$account->enabled ? 'success' : 'neutral'">{{ $account->enabled ? translate('enabled') : translate('Disabled') }}</x-k.badge>
            <x-k.badge :tone="$writeState->tone()">{{ translate($writeState->labelKey()) }}</x-k.badge>
        </div>
        <x-k.button :href="route('admin.sales-channels.accounts.show', $account)">{{ translate('open_account') }}</x-k.button>
    </header>

    <ul class="k-berth__waits">
        @foreach ($waits as [$words, $count, $address])
            <li @class(['is-none' => $count === 0])><a href="{{ $address }}"><b class="k-num">{{ number_format($count) }}</b>{{ $words }}</a></li>
        @endforeach
    </ul>

    <details class="k-berth__more" @if ($account->missing_permissions || $connectionTone === 'danger') open @endif>
        <summary>{{ translate('who_sends_the_orders_and_what_was_read') }}</summary>
        <div class="k-berth__who">
            <div aria-hidden="true">@foreach ($whoSends as [$mode, , $count])@if ($count > 0)<i class="{{ $mode }}" style="--k-many: {{ $count }}"></i>@endif @endforeach</div>
            <ul>@foreach ($whoSends as [$mode, $words, $count, $address])<li class="{{ $mode }}"><a href="{{ $address }}"><i aria-hidden="true"></i>{{ $words }} <b class="k-num">{{ number_format($count) }}</b></a></li>@endforeach</ul>
        </div>

        <dl class="k-berth__facts">
            <div>
                <dt>{{ translate('switched_on_modes') }}</dt>
                <dd>@forelse ($card['capabilities'] as $capability)<span class="k-berth__step">{{ translate($capability->labelKey()) }}</span>@empty{{ translate('disabled_no_mode') }}@endforelse</dd>
            </div>
            <div>
                <dt>{{ translate('connection') }}</dt>
                <dd><x-k.badge :tone="$connectionTone">{{ translate($account->connectionStatus()->labelKey()) }}</x-k.badge>@if ($account->connection_checked_at) <small>{{ translate('last_checked') }}: {{ $account->connection_checked_at->diffForHumans() }}</small>@endif
                    @if ($account->missing_permissions)<p>{{ translate('missing_permissions') }}: <bdi dir="ltr">{{ implode(', ', $account->missing_permissions) }}</bdi></p>@endif</dd>
            </div>
            <div>
                <dt>{{ translate('last_sync') }}</dt>
                <dd>
                    <ul class="k-berth__reads">
                        @foreach ($card['resources'] as $resource)
                            @php($state = $states->get($resource))
                            <li @class(['is-read' => $state?->last_success_at, 'is-waiting' => $state?->backoff_until?->isFuture()])>
                                <b>{{ $labels->syncResource($resource) }}</b>
                                <small>{{ $state?->last_success_at?->diffForHumans() ?? translate('never_run') }}</small>
                                @if ($state?->backoff_until?->isFuture())<small>{{ translate('backing_off_until') }} <span class="k-num">{{ $state->backoff_until->format('H:i') }}</span></small>@endif
                            </li>
                        @endforeach
                    </ul>
                </dd>
            </div>
        </dl>
        <p>{{ translate($writeState->helpKey()) }}</p>
    </details>
</article>
