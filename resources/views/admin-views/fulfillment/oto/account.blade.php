@extends('layouts.admin.app')

@section('title', $account->name . ', OTO')

@section('content')
    @php
        use App\Services\Fulfillment\AccountOfThePage;
    @endphp
    <x-k.area name="supply" script />
    <div class="content container-fluid k-dock k-oto">
        <x-k.page-header :title="$account->name" :subtitle="'OTO, ' . translate($account->environment->labelKey())" :back="route('admin.fulfillment-providers.oto.index')">
            <x-slot:actions><x-k.button variant="secondary" :href="route('admin.fulfillment-providers.desk.places', ['carrier' => 'oto', AccountOfThePage::FIELD => $account->id])">{{ translate('oto_stock_and_money_of_this_account') }}</x-k.button></x-slot:actions>
        </x-k.page-header>
        <x-k.tabs :items="array_map(static fn (string $name): array => ['label' => translate('oto_tab_' . $name), 'href' => route('admin.fulfillment-providers.oto.show', [$account->id, $name]), 'active' => $name === $tab], $tabs)" />
        @if ($errors->any())
            <div class="k-harbour__wrong" role="alert"><x-k.icon name="alert" :size="18" /><span>@foreach ($errors->all() as $error)<b>{{ $error }}</b>@endforeach</span></div>
        @endif
        @include('admin-views.fulfillment.oto._' . $tab)
    </div>
@endsection
