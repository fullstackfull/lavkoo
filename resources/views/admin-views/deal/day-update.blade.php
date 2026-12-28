@php
    $language = webConfigList(name: 'pnc_language');
    $defaultLanguage = $language[0] ?? getDefaultLanguage();
@endphp
@extends('layouts.admin.app')

@section('title', translate('deal_Update'))

@section('content')
    <x-k.area name="deals" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('update_Deal_of_The_Day')" :subtitle="translate($deal['status'] ? 'it_stands_in_the_niche_now_and_a_change_is_seen_at_once' : 'it_does_not_stand_in_the_niche_switch_it_on_in_the_list')" :back="route('admin.deal.day')" :backLabel="translate('deal_of_the_day')" />
        <x-k.bench>
            <form action="{{route('admin.deal.day-update',[$deal['id']]) }}" method="post" novalidate="novalidate"
                  class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate">
                @csrf
                @include('admin-views.deal.partials._name-in-every-language', ['example' => translate('Daily_Spotlight_Deal')])
                @include('admin-views.deal.partials._which-product', ['chosen' => $deal['product_id']])
                <x-k.save>
                    <button type="reset" id="reset" class="btn btn-secondary px-4 reset-button">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary px-4">{{ translate('update') }}</button>
                </x-k.save>
            </form>
            <x-slot:side>@include('admin-views.deal.partials._niche-of-the-day')</x-slot:side>
        </x-k.bench>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/search-product.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/deal.js') }}"></script>
    <script>
        $('.search-all-type-product').off('focus click');
    </script>
@endpush
