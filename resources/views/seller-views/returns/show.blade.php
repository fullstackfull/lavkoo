@extends('layouts.seller.app')

@section('title', translate('return') . ' ' . $return->reference)

@php
    use App\Services\SellerCenter\Moment;
    use App\Services\SellerCenter\Shell;

    $name = $product?->getRawOriginal('name') ?? translate($return->product_id ? 'a_product_that_was_deleted' : 'the_whole_order');
    $orderUrl = $return->order_id ? Shell::route('seller.orders.show', $return->order_id) : null;
    $goesOn = $return->isOpen() && $mayWork;
@endphp

@section('content')
    <x-k.page-header :title="translate('return')" :back="route('seller.returns.index')" :backLabel="translate('nav_returns')" />

    <article class="k-pane k-epistle {{ $return->isOpen() ? 'is-high' : '' }}">
        <header>
            <x-k.scene :name="$return->status === 'in_transit' ? 'van' : ($return->status === 'restocked' ? 'shelf' : 'parcel_open')" :height="104" />
            <p class="k-epistle__when"><bdi class="k-num" dir="ltr">{{ $return->reference }}</bdi>{{ translate('list_comma') }}{{ dateForItsReaders($return->created_at, 'l j F Y') }}</p>
            <span class="k-epistle__stamp">@include('seller-views.returns._state')</span>
        </header>

        <section>
            <ul class="k-epistle__goods"><li><a @if ($product && ($goodsUrl = Shell::route('seller.products.index', ['ids' => $product->id]))) href="{{ $goodsUrl }}" @endif>
                <img src="{{ getStorageImages(path: $product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="52" height="62">
                <b dir="auto">{{ $name }}</b>
                <span>{{ translate('pieces') }}: <span class="k-num">{{ $return->qty }}</span></span>
            </a></li></ul>
            <x-k.facts lines>
                @if ($return->order_id)<div><dt>{{ translate('order') }}</dt><dd>@if ($orderUrl)<a href="{{ $orderUrl }}">@endif<bdi class="k-num">{{ $return->order_id }}</bdi>@if ($orderUrl)</a>@endif</dd></div>@endif
                @if ($return->reason)<div><dt>{{ translate('why_they_come_back') }}</dt><dd dir="auto">{{ $return->reason }}</dd></div>@endif
                @if ($return->carrier)<div><dt>{{ translate('who_brings_it') }}</dt><dd dir="auto">{{ $return->carrier }}</dd></div>@endif
                @if ($return->tracking_number)<div><dt>{{ translate('tracking_number') }}</dt><dd><bdi class="k-num" dir="ltr">{{ $return->tracking_number }}</bdi></dd></div>@endif
                @if ($return->received_at)<div><dt>{{ translate('they_arrived_on') }}</dt><dd>{{ Moment::stamp($return->received_at, true) }}</dd></div>@endif
                @if ($return->note)<div><dt>{{ translate('note') }}</dt><dd dir="auto">{{ $return->note }}</dd></div>@endif
            </x-k.facts>
        </section>

        @if ($goesOn)
            <section>
                <h2>{{ translate('when_the_goods_are_in_your_hands') }}</h2>
                @if ($return->product_id)
                    @include('partials._receive-returned-goods', ['action' => route('seller.returns.receive', $return->id), 'number' => $return->id])
                @else
                    <form action="{{ route('seller.returns.receive', $return->id) }}" method="post">@csrf <button class="k-btn k-btn--primary">{{ translate('save_that_it_arrived') }}</button></form>
                @endif
            </section>
            @if ($return->status === 'authorized')
                <section>
                    <h2>{{ translate('they_are_on_their_way') }}</h2>
                    <form action="{{ route('seller.returns.in-transit', $return->id) }}" method="post" class="k-receive">
                        @csrf
                        <x-k.field :label="translate('who_brings_it')" for="return-carrier" :error="$errors->first('carrier')"><input type="text" class="form-control" id="return-carrier" name="carrier" maxlength="120" dir="auto" value="{{ old('carrier') }}"></x-k.field>
                        <x-k.field :label="translate('tracking_number_optional')" for="return-tracking" :error="$errors->first('tracking_number')"><input type="text" class="form-control" id="return-tracking" name="tracking_number" maxlength="120" dir="ltr" value="{{ old('tracking_number') }}"></x-k.field>
                        <button class="k-btn k-btn--secondary">{{ translate('save_that_they_are_on_their_way') }}</button>
                    </form>
                </section>
            @endif
            <section>
                <h2>{{ translate('you_do_not_take_them_back') }}</h2>
                <form action="{{ route('seller.returns.reject', $return->id) }}" method="post" class="k-receive">
                    @csrf
                    <x-k.field :label="translate('say_why_so_that_the_customer_can_be_told')" for="return-reason" required :error="$errors->first('reason')"><input type="text" class="form-control" id="return-reason" name="reason" maxlength="255" dir="auto" required value="{{ old('reason') }}"></x-k.field>
                    <button class="k-btn k-btn--secondary">{{ translate('do_not_take_them_back') }}</button>
                </form>
            </section>
        @endif

        @if ($lines !== [])
            <section>
                <h2>{{ translate('what_the_refund_did_to_your_balance') }}</h2>
                <x-k.facts lines>
                    @foreach ($lines as $line)
                        <div><dt>{{ $line['description'] ?? translate($line['entry_type']) }}</dt><dd class="k-num" dir="ltr">{{ $line['credit'] > 0 ? '+' : '−' }} {{ accountMoney(currencyCode: $line['currency'], amount: max($line['credit'], $line['debit'])) }}</dd></div>
                    @endforeach
                </x-k.facts>
            </section>
        @endif
    </article>
@endsection
