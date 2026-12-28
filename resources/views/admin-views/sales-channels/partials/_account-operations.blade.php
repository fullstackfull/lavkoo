{{-- The traffic of this account: what we read from the channel, and what we send to it. Each is a button that posts; opening this page calls nothing.
     Expects $account, $writeState, $syncStates, $syncResources, $syncSupported, $publishing, $labels, $errors. --}}
@use('Illuminate\Support\Str')
<x-k.part :title="translate('synchronise')" :lead="translate('synchronise_help')">
    <ul class="k-reads">
        @foreach ([...$syncResources, 'publish_stock', 'publish_price'] as $resource)
            @php
                $state = $syncStates->get($resource);
                $publishes = str_starts_with($resource, 'publish_');
                $supported = $publishes || in_array($resource, $syncSupported, true);
            @endphp
            @continue($state === null && $publishes)
            <li @class(['is-none' => ! $supported, 'is-failing' => ($state?->consecutive_failures ?? 0) > 0, 'is-read' => $supported && $state?->last_success_at, 'is-ours' => $publishes])>
                <h3>{{ $labels->syncResource($resource) }}</h3>
                @unless ($supported)
                    <p>{{ translate('this_channel_has_nothing_to_read_here') }}</p>
                @else
                    <div>
                        @if ($state?->lease_expires_at?->isFuture())
                            <x-k.badge tone="info">{{ translate('running') }}</x-k.badge>
                        @elseif (($state?->consecutive_failures ?? 0) > 0)
                            <x-k.badge tone="danger">{{ translate('failing') }} ({{ $state->consecutive_failures }})</x-k.badge>
                            @if ($state->backoff_until?->isFuture())<small>{{ translate('backing_off_until') }}: {{ dateForItsReaders(date: $state->backoff_until, format: 'j F Y, H:i') }}</small>@endif
                        @elseif ($state?->backoff_until?->isFuture())
                            <x-k.badge tone="warning">{{ translate('backing_off_until') }}: {{ dateForItsReaders(date: $state->backoff_until, format: 'j F Y, H:i') }}</x-k.badge>
                        @elseif ($state?->last_success_at)
                            <x-k.badge tone="success">{{ translate('ok') }}</x-k.badge>
                        @else
                            <x-k.badge>{{ translate('never_run') }}</x-k.badge>
                        @endif
                        @if ($state?->last_success_at)<small>{{ translate('last_success') }}: {{ dateForItsReaders(date: $state->last_success_at, format: 'j F Y, H:i') }}</small>@endif
                    </div>
                    <p>@if ($state?->last_error)<span class="is-bad"><bdi>{{ Str::limit($state->last_error, 160) }}</bdi></span>@endif @if ($state?->stats){{ translate('last_run_result') }}: {{ $labels->statsLine((array) $state->stats) }}@endif</p>
                    @unless ($publishes)
                        <form method="POST" action="{{ route('admin.sales-channels.accounts.sync', ['account' => $account, 'resource' => $resource]) }}">@csrf
                            <x-k.button type="submit" icon="download">{{ translate('sync_now') }}</x-k.button>
                        </form>
                    @endunless
                @endunless
            </li>
        @endforeach
    </ul>
</x-k.part>

<x-k.part :title="translate('publish_to_the_channel')" :lead="translate('publish_to_the_channel_help')">
    <div class="k-sends">
        <ul>
            @foreach ([['linked_listings', $publishing['mapped']], ['listings_opted_in_for_stock', $publishing['stock']], ['listings_opted_in_for_price', $publishing['price']]] as [$words, $count])
                <li style="--k-part: {{ $publishing['listings'] > 0 ? round($count / $publishing['listings'], 3) : 0 }}"><span>{{ translate($words) }}</span><b class="k-num">{{ $count }} / {{ $publishing['listings'] }}</b><i aria-hidden="true"></i></li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('admin.sales-channels.accounts.publish', ['account' => $account, 'kind' => 'stock']) }}">@csrf
            @if ($writeState->sendsForReal())
                <x-k.word tone="warning">{{ translate('this_sends_to_the_channel_for_real') }}</x-k.word>
                <label class="k-tickline"><input class="form-check-input" type="checkbox" name="confirm_live" value="1"><span>{{ translate('confirm_that_this_is_sent_for_real') }}</span></label>
            @elseif ($writeState->isRehearsal())
                <x-k.word>{{ translate('rehearsal_only_nothing_is_sent') }}: {{ translate('rehearsal_publish_help') }}</x-k.word>
            @else
                <x-k.word>{{ translate($writeState->helpKey()) }}</x-k.word>
            @endif
            @foreach (['stock', 'price', 'shipments'] as $kind)
                @if ($errors->getBag('publish_' . $kind)->has('confirm_live'))<p class="k-field__error" role="alert">{{ $errors->getBag('publish_' . $kind)->first('confirm_live') }}</p>@endif
            @endforeach
            <div class="k-sends__do">
                <button class="k-btn" type="submit"><x-k.icon name="layers" :size="18" />{{ translate('publish_confirmed_stock') }}</button>
                <button class="k-btn" type="submit" formaction="{{ route('admin.sales-channels.accounts.publish', ['account' => $account, 'kind' => 'price']) }}"><x-k.icon name="coins" :size="18" />{{ translate('publish_manual_prices') }}</button>
                <button class="k-btn" type="submit" formaction="{{ route('admin.sales-channels.accounts.publish', ['account' => $account, 'kind' => 'shipments']) }}"><x-k.icon name="truck" :size="18" />{{ translate('report_linked_shipments') }}</button>
                <button class="k-btn" type="submit" formaction="{{ route('admin.sales-channels.accounts.publish', ['account' => $account, 'kind' => 'settle']) }}"><x-k.icon name="refresh" :size="18" />{{ translate('follow_up_what_the_channel_queued') }}</button>
            </div>
        </form>
    </div>
</x-k.part>
