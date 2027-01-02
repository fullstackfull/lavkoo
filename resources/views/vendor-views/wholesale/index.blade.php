@php use App\Services\Storefront\StorefrontChoice; @endphp
@extends('layouts.vendor.app')

@section('title', translate('wholesale_prices'))

@section('content')
    <x-k.area name="wholesale" />
    <div class="content container-fluid k-trade">
        <x-k.page-header :title="translate('wholesale_prices')" :subtitle="translate('give_a_group_its_own_price_for_your_goods_nobody_else_sees_it')" />
        @if ($groups->isEmpty())
            <x-k.pane><x-k.empty icon="store" :title="translate('there_is_no_group_yet')" :text="translate('the_shop_makes_the_groups_and_you_give_them_your_prices')" /></x-k.pane>
        @else
            <ul class="k-trade__groups">
                @foreach ($groups as $group)
                    <li><a href="{{ route('vendor.wholesale.show', $group->id) }}">
                        <span class="k-trade__off" aria-hidden="true"><i></i></span>
                        <span class="k-trade__called"><b dir="auto">{{ $group->name }}</b>@if ($group->storefront_country)<small><bdi>{{ StorefrontChoice::nameOf(country: $group->storefront_country) }}</bdi></small>@endif</span>
                        <x-k.facts :items="[[translate('your_prices'), number_format($group->own_prices_count)]]" />
                        <x-k.icon name="chevron-end" :directional="true" :size="18" />
                    </a></li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
