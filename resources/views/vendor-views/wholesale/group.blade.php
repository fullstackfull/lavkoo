@extends('layouts.vendor.app')

@section('title', $group->name)

@section('content')
    <x-k.area name="supply" script />
    <x-k.area name="wholesale" script />
    <div class="content container-fluid k-trade">
        <x-k.page-header :title="$group->name" :subtitle="translate('give_a_group_its_own_price_for_your_goods_nobody_else_sees_it')" :back="route('vendor.wholesale.index')" :backLabel="translate('wholesale_prices')" />
        @if ($errors->any())<div class="k-word k-word--danger" role="alert"><x-k.icon name="alert" :size="17" /><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @include('partials.wholesale._prices', [
            'to' => static fn (string $door, array $with = []): string => route('vendor.wholesale.' . $door, ['group' => $group->id] + $with),
            'findsAt' => route('vendor.wholesale.find'),
        ])
    </div>
@endsection
