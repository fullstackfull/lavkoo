{{-- The same part a customer sees, drawn by the same answer, on a telephone and on a computer and in every language that is asked for. --}}
@extends('layouts.admin.app')

@section('title', translate('pay_plan_preview'))

@section('content')
    <x-k.area name="payments" />
    <x-k.area name="pay-plans" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('pay_plan_preview')" :subtitle="translate('pay_plan_nothing_is_paid_and_no_request_is_started')" />
        @include('admin-views.payments.plans._head', ['current' => 'preview', 'here' => static fn (string $key): string => route('admin.payments.plans.preview', ['market' => $key])])

        <form action="{{ route('admin.payments.plans.preview') }}" method="get" class="k-pay-ask k-pay-ask--preview">
            <input type="hidden" name="market" value="{{ $market->key }}">
            <x-k.field :label="translate('pay_plan_number_of_the_product')" for="preview-product"><input class="form-control k-num" type="number" min="1" id="preview-product" name="product" value="{{ $asked['product'] ?? '' }}" required></x-k.field>
            @if ($variants !== [])
                <x-k.field :label="translate('variant')" for="preview-variant"><select class="form-select" id="preview-variant" name="variant"><option value=""></option>@foreach ($variants as $variant)<option @selected(($asked['variant'] ?? null) === $variant)>{{ $variant }}</option>@endforeach</select></x-k.field>
            @endif
            <x-k.field :label="translate('quantity')" for="preview-quantity"><input class="form-control k-num" type="number" min="1" id="preview-quantity" name="quantity" value="{{ $asked['quantity'] ?? 1 }}"></x-k.field>
            <x-k.field :label="translate('pay_plan_price_of_one_on_offer') . ' (' . $market->currency . ')'" for="preview-sale"><input class="form-control k-num" id="preview-sale" name="sale_price" inputmode="decimal" dir="ltr" value="{{ $asked['sale_price'] ?? '' }}"></x-k.field>
            <x-k.field :label="translate('pay_plan_where_it_stands')" for="preview-place"><select class="form-select" id="preview-place" name="place">@foreach (\App\Services\Payments\PayPlans\Data\PlanSettings::PLACES as $place)<option value="{{ $place }}" @selected(($asked['place'] ?? null) === $place)>{{ \App\Services\Payments\PayPlans\Desk\WordsOfThePlans::field($place) }}</option>@endforeach</select></x-k.field>
            <x-k.field :label="translate('by_which_settings')" for="preview-of"><select class="form-select" id="preview-of" name="of"><option value="draft">{{ translate($draft->isBegun ? 'your_draft' : 'what_is_in_force') }}</option>@if ($draft->isBegun)<option value="in_force" @selected(($asked['of'] ?? null) === 'in_force')>{{ translate('what_is_in_force') }}</option>@endif</select></x-k.field>
            <x-k.button type="submit" variant="primary" icon="eye">{{ translate('show') }}</x-k.button>
        </form>

        @if (isset($asked['product']) && $product === null)
            <x-k.empty :title="translate('pay_plan_this_product_is_not_sold_in_this_market')" />
        @elseif ($product)
            <h2 class="k-title"><bdi>{{ $product->name }}</bdi></h2>
            @foreach ($languages as $language)
                <section class="k-pane k-pay-pad k-plan-eyes">
                    <h3>{{ $language['name'] ?? $language['code'] }}</h3>
                    @foreach (['phone' => translate('pay_plan_on_a_telephone'), 'computer' => translate('pay_plan_on_a_computer')] as $screen => $word)
                        <figure class="is-{{ $screen }}"><figcaption>{{ $word }}</figcaption><iframe src="{{ route('admin.payments.plans.preview.frame', ['language' => $language['code'], 'market' => $market->key] + $asked) }}" title="{{ $word }}" loading="lazy"></iframe></figure>
                    @endforeach
                </section>
            @endforeach
        @endif
    </div>
@endsection
