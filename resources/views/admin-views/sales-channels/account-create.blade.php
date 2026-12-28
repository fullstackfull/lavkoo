@extends('layouts.admin.app')

@use('App\Services\SalesChannels\Support\ChannelSettings')
@use('App\Services\Storefront\StorefrontChoice')

@section('title', translate('add_channel_account'))

@section('content')
    <x-k.area name="channels" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('add_channel_account')" :subtitle="translate('add_channel_account_subtitle')" :back="route('admin.sales-channels.index')" :back-label="translate('Channels_Hub')" />

        @if ($channel === null)
            <div class="k-gateways">
                @foreach ($channels as $choice)
                    <article>
                        <h2>{{ translate($choice->labelKey()) }}</h2>
                        {{-- Per channel, by the channel's own key: the two-way guess showed every noon card Trendyol's words (H2-02). --}}
                        <p>{{ translate('connect_' . $choice->value . '_help') }}</p>
                        @if (ChannelSettings::marketsOf($choice->value) !== [])
                            <ul aria-label="{{ translate('markets') }}">
                                @foreach (ChannelSettings::marketsOf($choice->value) as $market)
                                    <li><img src="{{ StorefrontChoice::flagOf(country: $market) }}" alt="" width="22" height="22" loading="lazy">{{ StorefrontChoice::nameOf(country: $market) }}</li>
                                @endforeach
                            </ul>
                        @endif
                        <x-k.button variant="primary" icon="plug" :href="route('admin.sales-channels.accounts.create', ['channel' => $choice->value])">{{ translate('connect_' . $choice->value) }}</x-k.button>
                    </article>
                @endforeach
            </div>
        @else
            @if ($errors->any())
                <x-k.word tone="danger" class="mb-4"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></x-k.word>
            @endif

            <x-k.bench>
                <form method="POST" action="{{ route('admin.sales-channels.accounts.store') }}" autocomplete="off">
                    @csrf
                    <input type="hidden" name="channel" value="{{ $channel->value }}">
                    @include('admin-views.sales-channels.partials._account-fields', ['creating' => true, 'account' => null, 'secretsSet' => [], 'carrierCodesText' => ''])
                    <div class="k-proof"><x-k.step-up id="channel-account" action="credential_change" /></div>
                    <x-k.save making>
                        <x-k.button type="submit" variant="primary">{{ translate('create_account_disabled') }}</x-k.button>
                    </x-k.save>
                </form>
                <x-slot:side>
                    <x-k.look :title="translate($channel->labelKey())" :note="translate('a_new_account_is_created_disabled')">
                        <div class="k-newberth">
                            @include('admin-views.sales-channels.partials._ring', ['held' => 0, 'steps' => 8, 'market' => null])
                            <b data-k-mirror="name" data-k-empty="{{ translate('account_name') }}" dir="auto">{{ old('name') }}</b>
                            <x-k.badge>{{ translate('Disabled') }}</x-k.badge>
                        </div>
                    </x-k.look>
                    <x-k.button :href="route('admin.sales-channels.accounts.create')">{{ translate('choose_another_channel') }}</x-k.button>
                </x-slot:side>
            </x-k.bench>
        @endif
    </div>
@endsection
