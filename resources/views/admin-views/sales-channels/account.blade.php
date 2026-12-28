@extends('layouts.admin.app')

@section('title', $account->name . ': ' . translate('Sales_Channels'))

@section('content')
    <x-k.area name="channels" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$account->name" :back="route('admin.sales-channels.index')" :back-label="translate('Channels_Hub')">
            <x-slot:actions>
                <x-k.button icon="catalog" :href="route('admin.sales-channels.products.index', ['account' => $account->id])">{{ translate('Products_&_Channels') }}</x-k.button>
                <x-k.button icon="orders" :href="route('admin.sales-channels.orders.index', ['account' => $account->id])">{{ translate('Unified_Orders') }}</x-k.button>
                <x-k.button icon="history" :href="route('admin.sales-channels.logs.index', ['account' => $account->id])">{{ translate('Channel_API_Logs') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @if ($errors->any())
            <x-k.word tone="danger" class="mb-4"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></x-k.word>
        @endif

        @include('admin-views.sales-channels.partials._account-connection')
        <x-k.contents of="connection-file" />

        <div id="connection-file" class="k-linkfile">
            @include('admin-views.sales-channels.partials._account-safety')
            @include('admin-views.sales-channels.partials._ladder')
            @include('admin-views.sales-channels.partials._account-operations')
            @if ($webhook)
                @include('admin-views.sales-channels.partials._account-webhook')
            @endif

            <form method="POST" action="{{ route('admin.sales-channels.accounts.update', $account) }}" autocomplete="off">
                @csrf
                @include('admin-views.sales-channels.partials._account-fields', ['creating' => false, 'secretsSet' => $secretsSet])
                <div class="k-proof"><x-k.step-up id="channel-account" action="credential_change" /></div>
                <x-k.save>
                    <x-k.button type="submit" variant="primary">{{ translate('save_settings') }}</x-k.button>
                </x-k.save>
            </form>

            @include('admin-views.sales-channels.partials._account-matrix')
        </div>
    </div>
@endsection
