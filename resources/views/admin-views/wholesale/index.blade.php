@php use App\Services\Storefront\StorefrontChoice; @endphp
@extends('layouts.admin.app')

@section('title', translate('wholesale_prices'))

@section('content')
    <x-k.area name="wholesale" />
    <div class="content container-fluid k-trade">
        <x-k.page-header :title="translate('wholesale_prices')" :subtitle="translate('a_pharmacy_or_a_salon_buys_here_at_prices_of_its_own')">
            <x-slot:actions><button type="button" class="k-btn k-btn--primary" data-k-make><x-k.icon name="plus" :size="16" />{{ translate('a_new_group') }}</button></x-slot:actions>
        </x-k.page-header>
        @include('admin-views.wholesale._head', ['at' => 'groups'])

        <x-k.maker :open="$groups->isEmpty() || $errors->any()">
            <form method="post" action="{{ route('admin.wholesale.groups.store') }}" class="k-pane k-sheet">
                @csrf
                @include('admin-views.wholesale._group-form', ['group' => null])
                <x-k.save making><button class="k-btn k-btn--primary">{{ translate('make_the_group') }}</button></x-k.save>
            </form>
        </x-k.maker>

        @if ($sold !== [])
            <section class="k-pane k-night k-stage k-trade__month" aria-label="{{ translate('what_the_groups_bought') }}">
                <h2>{{ translate('bought_by_the_groups_this_month') }}</h2>
                <div class="k-trade__sums">
                    @foreach ($sold as $money)
                        <p><b class="k-num">{{ orderMoney(order: $money, amount: $money['paid']) }}</b><span>{{ translate('less_than_everybody_pays') }}: <bdi class="k-num">{{ orderMoney(order: $money, amount: $money['less']) }}</bdi></span></p>
                    @endforeach
                </div>
                <a class="k-round" href="{{ route('admin.wholesale.report') }}" aria-label="{{ translate('what_the_groups_bought') }}"><x-k.icon name="arrow-out" :directional="true" /></a>
            </section>
        @endif

        @if ($groups->isNotEmpty())
            <ul class="k-trade__groups">
                @foreach ($groups as $group)
                    <li @class(['is-off' => !$group->is_active])>
                        <a href="{{ route('admin.wholesale.groups.show', $group->id) }}">
                            <span class="k-trade__off" aria-hidden="true"><i style="--k-left: {{ 100 - min(90, $group->percent) }}%"></i></span>
                            <span class="k-trade__called"><b dir="auto">{{ $group->name }}</b><small>@if ($group->storefront_country)<bdi>{{ StorefrontChoice::nameOf(country: $group->storefront_country) }}</bdi>@endif<span>{{ $group->is_active ? translate('group_is_on') : translate('group_is_off') }}</span></small></span>
                            <x-k.facts :items="[
                                [translate('off_every_price'), $group->percent > 0 ? percentInFigures(figure: $group->percent) : null],
                                [translate('smallest_order'), $group->minimum_order > 0 ? $words->smallestOrderInWords(group: $group) : null],
                                [translate('members'), number_format($group->members_count)],
                                [translate('prices_of_its_own'), number_format($group->prices_count)],
                            ]" />
                            <x-k.icon name="chevron-end" :directional="true" :size="18" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
