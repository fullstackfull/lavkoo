@extends('layouts.admin.app')

@section('title', translate('keys_and_webhooks'))

@php use App\Services\Marketplace\WordsOfTheShopsTools; @endphp

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('keys_and_webhooks')" :subtitle="translate('what_acts_as_a_shop_without_a_person_and_what_the_platform_calls')" />
        @include('admin-views.marketplace.seller-operations._nav')
        @include('admin-views.marketplace.seller-operations._seller-filter')

        <section class="k-passes">
            <h2 class="k-title">{{ translate('api_keys') }}<small>{{ translate('only_the_prefix_is_stored_the_key_itself_cannot_be_recovered') }}</small></h2>
            @if ($keys === null)
                <x-k.empty scene="rings_link" :title="translate('not_installed')" />
            @elseif ($keys->isEmpty())
                <x-k.empty scene="rings_link" :title="translate('no_seller_has_issued_a_key_yet')" :text="translate('a_key_is_created_by_a_seller_and_shown_to_them_once')" />
            @else
                <ul>
                    @foreach ($keys as $key)
                        <li @class(['k-pass', 'is-out' => ! $key->isUsable()])>
                            <header><x-k.icon name="key" :size="20" /><h3><bdi>{{ $key->name }}</bdi><small><bdi>{{ $shops[$key->seller_id]['name'] ?? '#' . $key->seller_id }}</bdi></small></h3></header>
                            <p class="k-pass__code k-num">sk_seller_{{ $key->prefix }}…</p>
                            <dl>
                                <div><dt>{{ translate('what_it_may_do') }}</dt><dd>{{ empty($key->scopes) ? translate('nothing_at_all') : implode('، ', array_map(WordsOfTheShopsTools::allowed(...), $key->scopes)) }}</dd></div>
                                <div><dt>{{ translate('last_used') }}</dt><dd>{{ $key->last_used_at ? dateForItsReaders($key->last_used_at, 'j M Y, h:i A') : translate('never_used') }}</dd></div>
                            </dl>
                            <footer>
                                <span @class(['is-good' => $key->isUsable()])>{{ translate($key->isUsable() ? 'the_key_works' : 'the_key_no_longer_works') }}</span>
                                @if ($key->isUsable())
                                    <form method="POST" action="{{ route('admin.marketplace.seller-operations.revoke-key') }}">
                                        @csrf
                                        <input type="hidden" name="id" value="{{ $key->id }}">
                                        <button class="k-btn k-btn--quiet k-btn--sm" data-k-sure="{{ translate('stop_whatever_uses_it') }}">{{ translate('revoke') }}</button>
                                    </form>
                                @endif
                            </footer>
                        </li>
                    @endforeach
                </ul>
                {{ $keys->links() }}
            @endif
        </section>

        <section class="k-passes">
            <h2 class="k-title">{{ translate('webhook_endpoints') }}</h2>
            @if ($health['installed'])
                @if ($health['delivered'] + $health['failed'] + $health['pending'] > 0)
                    <div class="k-passes__day"><h3>{{ translate('last_24h') }}</h3>@include('admin-views.marketplace.partials.supply._sent-today', ['health' => $health])</div>
                @endif
            @endif
            @if ($webhooks === null)
                <x-k.empty scene="rings_link" :title="translate('not_installed')" />
            @elseif ($webhooks->isEmpty())
                <x-k.empty scene="rings_link" :title="translate('no_seller_has_added_an_endpoint_yet')" :text="translate('nothing_is_called_until_a_seller_adds_one')" />
            @else
                <ul>
                    @foreach ($webhooks as $webhook)
                        <li @class(['k-pass', 'is-out' => $webhook->status === 'disabled'])>
                            <header><x-k.icon name="send" :size="20" /><h3><bdi>{{ $webhook->name }}</bdi><small><bdi>{{ $shops[$webhook->seller_id]['name'] ?? '#' . $webhook->seller_id }}</bdi></small></h3></header>
                            <p class="k-pass__code k-num">{{ $webhook->url }}</p>
                            <dl><div><dt>{{ translate('it_is_told') }}</dt><dd>{{ empty($webhook->events) ? translate('nothing_at_all') : implode('، ', array_map(WordsOfTheShopsTools::told(...), $webhook->events)) }}</dd></div></dl>
                            <footer>
                                @if ($webhook->status === 'disabled')
                                    <span class="is-bad">{{ translate('switched_off') }}<small>{{ translate($webhook->disabled_reason ?? 'webhook_disabled') }}</small></span>
                                @elseif ($webhook->last_success_at === null && $webhook->last_failure_at === null)
                                    <span>{{ translate('never_called') }}</span>
                                @elseif ($webhook->consecutive_failures > 0)
                                    <span class="is-soon">{{ translate('failed_one_after_the_other') }}: <b class="k-num">{{ $webhook->consecutive_failures }}</b></span>
                                @else
                                    <span class="is-good">{{ translate('it_answers') }}</span>
                                @endif
                                @if ($webhook->status !== 'disabled')
                                    <form method="POST" action="{{ route('admin.marketplace.seller-operations.disable-webhook') }}">
                                        @csrf
                                        <input type="hidden" name="id" value="{{ $webhook->id }}">
                                        <button class="k-btn k-btn--quiet k-btn--sm" data-k-sure="{{ translate('no_longer_call_it') }}">{{ translate('switch_off') }}</button>
                                    </form>
                                @endif
                            </footer>
                        </li>
                    @endforeach
                </ul>
                {{ $webhooks->links() }}
            @endif
        </section>
    </div>
@endsection
