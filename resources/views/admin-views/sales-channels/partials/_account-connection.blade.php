{{-- Who this account is, and what the last test of its connection found. A test only reads, and a good result switches nothing on. Expects $account, $labels, $rungs. --}}
@use('App\Services\Storefront\StorefrontChoice')
<section class="k-linkhead">
    @include('admin-views.sales-channels.partials._ring', ['held' => collect($rungs)->where('held', true)->count(), 'steps' => count($rungs), 'market' => $account->market])
    <x-k.facts :items="[
        [translate('channel'), translate($account->channelCode()?->labelKey() ?? 'channel')],
        [translate('market'), $account->market ? StorefrontChoice::nameOf(country: $account->market) : null],
        [translate('environment'), $labels->environment($account->environment)],
        [translate('seller'), $account->seller_id === 0 ? translate('platform') : '#' . $account->seller_id],
        [translate('last_synced'), $account->last_synced_at ? dateForItsReaders(date: $account->last_synced_at, format: 'j F Y, H:i') : null],
        [translate('created'), $account->created_at ? dateForItsReaders(date: $account->created_at, format: 'j F Y') : null],
    ]" />
    <div class="k-linkhead__test">
        <h2>{{ translate('connection') }} <x-k.badge :tone="$account->connectionStatus()->isUsable() ? 'success' : ($account->connection_status === 'untested' ? 'neutral' : 'danger')">{{ translate($account->connectionStatus()->labelKey()) }}</x-k.badge></h2>
        @if ($account->connection_checked_at)<p>{{ translate('last_checked') }}: {{ dateForItsReaders(date: $account->connection_checked_at, format: 'j F Y, H:i') }}</p>@endif
        @if ($account->connection_message)<p><bdi>{{ $account->connection_message }}</bdi></p>@endif
        @if ($account->last_error)<p class="is-bad">{{ translate('last_error') }}: <bdi>{{ $account->last_error }}</bdi></p>@endif
        @if ($account->granted_permissions)<p>{{ translate('granted_permissions') }}: <bdi dir="ltr">{{ implode(', ', (array) $account->granted_permissions) }}</bdi></p>@endif
        @if ($account->missing_permissions)<p class="is-bad">{{ translate('missing_permissions') }}: <bdi dir="ltr">{{ implode(', ', (array) $account->missing_permissions) }}</bdi></p>@endif
        <form method="POST" action="{{ route('admin.sales-channels.accounts.test', $account) }}">@csrf
            <x-k.button type="submit" icon="pulse">{{ translate('test_connection') }}</x-k.button>
            <small>{{ translate('test_connection_help') }}</small>
        </form>
    </div>
</section>
