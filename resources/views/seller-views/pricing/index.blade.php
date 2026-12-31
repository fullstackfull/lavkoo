@extends('layouts.seller.app')

@section('title', translate('nav_pricing'))

@section('content')
    <x-k.page-header :title="translate('the_least_you_sell_for')" :subtitle="translate('a_price_below_it_is_refused_to_you_your_staff_and_your_rules')">
        <x-slot:actions><a class="k-btn k-btn--secondary" href="{{ route('seller.pricing.history') }}">{{ translate('nav_price_history') }}</a></x-slot:actions>
    </x-k.page-header>

    <article class="k-pane k-epistle">
        <header>
            <x-k.scene name="ticket" :height="104" />
            <span class="k-epistle__stamp">{{ translate($policy?->isBinding() ? 'it_holds' : 'switched_off') }}</span>
        </header>
        <section>
            <form action="{{ route('seller.pricing.save') }}" method="post" class="k-receive">
                @csrf @method('PUT')
                <x-k.field :label="translate('least_margin_over_the_cost')" for="floor-margin" :hint="translate('in_percent_of_what_the_goods_cost_you')" :error="$errors->first('min_margin_percent')">
                    <input type="number" class="form-control" id="floor-margin" name="min_margin_percent" min="0" max="1000" step="any" inputmode="decimal" value="{{ old('min_margin_percent', $policy?->min_margin_percent) }}" @disabled(!$mayWork)>
                </x-k.field>
                <x-k.field :label="translate('least_price_of_anything')" for="floor-price" :error="$errors->first('min_price')">
                    <input type="number" class="form-control" id="floor-price" name="min_price" min="0" step="any" inputmode="decimal" value="{{ old('min_price', $policy?->min_price) }}" @disabled(!$mayWork)>
                </x-k.field>
                <label><input type="hidden" name="enforce" value="0"><input type="checkbox" class="k-tick" name="enforce" value="1" @checked(old('enforce', $policy?->enforce)) @disabled(!$mayWork)> <span>{{ translate('refuse_a_price_that_is_lower') }}</span></label>
                @if ($mayWork)<button class="k-btn k-btn--primary">{{ translate('save') }}</button>@endif
            </form>
        </section>
        <section>
            <p>{{ translate('the_margin_is_worked_out_only_for_goods_whose_cost_you_wrote_down') }}</p>
            <p>{{ translate('goods_with_a_cost') }}: <b class="k-num">{{ number_format($withACost) }}</b> {{ translate('of') }} <b class="k-num">{{ number_format($inAll) }}</b></p>
        </section>
    </article>
@endsection
