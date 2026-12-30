@extends('layouts.admin.app')

@section('title', translate('returns'))

@php
    $places = ['' => ['all', null], 'authorized' => ['waiting_for_it_to_set_out', 'home'], 'in_transit' => ['on_the_way_back', 'truck'], 'received' => ['came_and_stays_off_the_shelf', 'check'], 'restocked' => ['back_on_the_shelf', 'layers'], 'rejected' => ['not_taken_back', 'close']];
    $all = array_sum($standing);
@endphp

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('returns')" :subtitle="translate('what_comes_back_from_customers_and_where_it_is_now')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--primary" data-bs-toggle="offcanvas" data-bs-target="#new-return" aria-controls="new-return"><x-k.icon name="plus" :size="16" />{{ translate('let_a_customer_send_something_back') }}</button>
            </x-slot:actions>
        </x-k.page-header>

        <form method="get" class="k-pane k-night k-homeward">
            <x-k.choose for="return-status" :label="translate('where_the_returns_are')">
                @foreach ($places as $place => [$word, $icon])
                    <x-k.choice :value="$place" @class(['is-all' => $place === '', 'is-aside' => $place === 'rejected', 'is-empty' => $place !== '' && empty($standing[$place])])>
                        @if ($icon)<x-k.icon :name="$icon" :size="19" />@endif<b class="k-num">{{ number_format($place === '' ? $all : $standing[$place] ?? 0) }}</b><span>{{ translate($word) }}</span>
                    </x-k.choice>
                @endforeach
            </x-k.choose>
            <select name="status" id="return-status" class="form-control" onchange="this.form.submit()" aria-label="{{ translate('where_the_returns_are') }}">
                @foreach ($places as $place => [$word])<option value="{{ $place }}" @selected((string) $status === $place)>{{ translate($word) }}</option>@endforeach
            </select>
        </form>

        @if ($returns->isEmpty())
            <x-k.empty scene="van" :title="translate($status ? 'nothing_stands_here' : 'no_returns_yet')" :text="translate('a_return_begins_when_you_let_a_customer_send_something_back')" />
        @else
            <ul class="k-back">@foreach ($returns as $r)@include('admin-views.marketplace.partials.supply._return')@endforeach</ul>
        @endif
        @if ($paginator && $paginator->hasPages()){{ $paginator->links() }}@endif
    </div>

    <div class="offcanvas offcanvas-end" tabindex="-1" id="new-return" aria-labelledby="new-return-title" @if ($errors->any() || old('qty')) data-k-sent-back @endif>
        <div class="offcanvas-header">
            <h2 class="offcanvas-title" id="new-return-title">{{ translate('let_a_customer_send_something_back') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('close') }}"></button>
        </div>
        <form class="offcanvas-body k-newone" action="{{ route('admin.marketplace.returns.store') }}" method="post">
            @csrf
            <x-k.field :label="translate('order_id')" for="return-order" :hint="translate('the_order_or_the_product_one_of_them_is_needed')" :error="$errors->first('order_id')"><input type="number" name="order_id" id="return-order" class="form-control" min="1" value="{{ old('order_id') }}" inputmode="numeric"></x-k.field>
            <x-k.field :label="translate('product')" for="return-product" :error="$errors->first('product_id')">
                @include('admin-views.marketplace.partials.supply._find', ['id' => 'return-product', 'value' => old('product_id'), 'known' => null, 'goes' => null, 'required' => false])
            </x-k.field>
            <div class="k-newone__two">
                <x-k.field :label="translate('how_many')" for="return-qty" required :error="$errors->first('qty')"><input type="number" name="qty" id="return-qty" class="form-control" min="1" value="{{ old('qty', 1) }}" required inputmode="numeric"></x-k.field>
                <x-k.field :label="translate('refund_request_id')" for="return-refund" :hint="translate('if_there_is_one')" :error="$errors->first('refund_request_id')"><input type="number" name="refund_request_id" id="return-refund" class="form-control" min="1" value="{{ old('refund_request_id') }}" inputmode="numeric"></x-k.field>
            </div>
            <x-k.field :label="translate('reason')" for="return-reason" :error="$errors->first('reason')"><input type="text" name="reason" id="return-reason" class="form-control" maxlength="120" value="{{ old('reason') }}"></x-k.field>
            <div class="k-shelfwards">
                <input type="hidden" name="restock" value="0">
                <input type="checkbox" class="form-check-input" name="restock" id="return-restock" value="1" @checked(old('restock') === '1')>
                <label for="return-restock"><b>{{ translate('it_is_expected_back_whole_and_fit_for_sale') }}</b><small>{{ translate('whoever_receives_the_goods_decides_it_when_they_are_here') }}</small></label>
            </div>
            <button class="k-btn k-btn--primary">{{ translate('let_it_come_back') }}</button>
        </form>
    </div>
@endsection
