@extends('layouts.admin.app')

@section('title', $account->name . ', OTO')

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid k-dock k-oto">
        <x-k.page-header :title="$account->name" :subtitle="'OTO, ' . translate($account->environment->labelKey())" :back="route('admin.fulfillment-providers.oto.index')" />
        <x-k.tabs :items="array_map(static fn (string $name): array => ['label' => translate('oto_tab_' . $name), 'href' => route('admin.fulfillment-providers.oto.show', [$account->id, $name]), 'active' => $name === $tab], $tabs)" />
        @if ($errors->any())
            <div class="k-harbour__wrong" role="alert"><x-k.icon name="alert" :size="18" /><span>@foreach ($errors->all() as $error)<b>{{ $error }}</b>@endforeach</span></div>
        @endif
        @include('admin-views.fulfillment.oto._' . $tab)
    </div>
@endsection
