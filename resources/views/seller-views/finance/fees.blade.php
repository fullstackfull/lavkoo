@extends('layouts.seller.app')

@section('title', translate('nav_fee_simulator'))

@php $money = static fn (string|int|float $amount): string => accountMoney(currencyCode: $answer['currency'], amount: $amount); @endphp

@section('content')
    <x-k.page-header :title="translate('nav_fee_simulator')" :subtitle="translate('what_remains_for_you_of_a_sale_before_you_set_its_price')" />

    <article class="k-pane k-epistle">
        <header><x-k.scene name="ticket" :height="104" /></header>
        <section>
            <form method="GET" class="k-receive">
                <x-k.field :label="translate('product')" for="fee-product" :hint="translate('or_write_a_price_without_choosing_one')">
                    <select class="form-control" id="fee-product" name="product_id">
                        <option value="">{{ translate('no_product_is_chosen') }}</option>
                        @foreach ($products as $product)<option value="{{ $product->id }}" @selected((int) ($asked['product_id'] ?? 0) === $product->id)>{{ $product->getRawOriginal('name') }}</option>@endforeach
                    </select>
                </x-k.field>
                <x-k.field :label="translate('price')" for="fee-price" :error="$errors->first('unit_price')"><input type="number" class="form-control" id="fee-price" name="unit_price" min="0" step="any" inputmode="decimal" value="{{ $asked['unit_price'] ?? '' }}"></x-k.field>
                <x-k.field :label="translate('pieces')" for="fee-pieces" :error="$errors->first('quantity')"><input type="number" class="form-control" id="fee-pieces" name="quantity" min="1" max="10000" inputmode="numeric" value="{{ $asked['quantity'] ?? 1 }}"></x-k.field>
                <x-k.field :label="translate('discount')" for="fee-discount" :error="$errors->first('discount')"><input type="number" class="form-control" id="fee-discount" name="discount" min="0" step="any" inputmode="decimal" value="{{ $asked['discount'] ?? '' }}"></x-k.field>
                <x-k.field :label="translate('discount_type')" for="fee-kind">
                    <select class="form-control" id="fee-kind" name="discount_type">
                        <option value="percent" @selected(($asked['discount_type'] ?? '') === 'percent')>{{ translate('percent') }}</option>
                        <option value="flat" @selected(($asked['discount_type'] ?? '') === 'flat')>{{ translate('flat') }}</option>
                    </select>
                </x-k.field>
                <button class="k-btn k-btn--primary">{{ translate('work_it_out') }}</button>
            </form>
        </section>
        @if ($answer !== null)
            <section>
                <h2>{{ translate('what_remains_for_you') }}: <span class="k-num">{{ $money($answer['seller_receives']) }}</span></h2>
                <x-k.facts lines>
                    <div><dt>{{ translate('the_goods') }}</dt><dd class="k-num">{{ $money($answer['gross']) }}</dd></div>
                    <div><dt>{{ translate('after_the_discount') }}</dt><dd class="k-num">{{ $money($answer['commissionable_amount']) }}</dd></div>
                    <div><dt>{{ translate('commission') }}@if ($answer['effective_rate_percent'] !== null) (<span class="k-num" dir="ltr">{{ $answer['effective_rate_percent'] }}%</span>)@endif</dt><dd class="k-num">{{ $money($answer['commission_amount']) }}</dd></div>
                </x-k.facts>
                <p class="k-epistle__quiet">{{ translate('disclaimer_fee_simulator') }}</p>
            </section>
        @endif
    </article>
@endsection
