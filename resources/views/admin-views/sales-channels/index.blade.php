@extends('layouts.admin.app')

@section('title', translate('Channels_Hub'))

@section('content')
    <x-k.area name="channels" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Channels_Hub')" :subtitle="translate('channels_hub_subtitle')">
            <x-slot:actions>
                <x-k.button variant="primary" icon="plus" :href="route('admin.sales-channels.accounts.create')">{{ translate('add_channel_account') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>
        {{-- What waits for a person carries its own count: a page nobody can find is the hole the collector closes. --}}
        @include('admin-views.sales-channels.partials._way', ['here' => 'index'])

        @include('admin-views.sales-channels.partials._global-switches')

        @if ($cards === [])
            <x-k.empty scene="parcel_open" :title="translate('no_channel_connected_yet')" :text="translate('no_channel_connected_yet_help')">
                <x-slot:action>
                    <x-k.button variant="primary" :href="route('admin.sales-channels.accounts.create')">{{ translate('connect_your_first_channel') }}</x-k.button>
                </x-slot:action>
            </x-k.empty>
        @else
            <div class="k-quay">
                <div class="k-quay__berths">
                    @foreach ($cards as $card)
                        @include('admin-views.sales-channels.partials._account-card')
                    @endforeach
                </div>
                @include('admin-views.sales-channels.partials._attention')
            </div>
        @endif
    </div>
@endsection
