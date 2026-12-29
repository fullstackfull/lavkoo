@php use App\Services\Deals\DealsByTheirDays; @endphp
@extends('layouts.admin.app')

@section('title', translate('Feature_Deal_Update'))

@section('content')
    <x-k.area name="deals" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Feature_Deal_Update')" :subtitle="$deal['title']" :back="route('admin.deal.feature')" :backLabel="translate('featured_deals')">
            <x-slot:actions>
                @include('admin-views.deal.partials._state', ['state' => DealsByTheirDays::stateOf(deal: $deal)])
                <a class="k-btn k-btn--secondary" href="{{ route('admin.deal.add-product', [$deal['id']]) }}"><x-k.icon name="bottle" :size="16" /> {{ translate('products') }}</a>
            </x-slot:actions>
        </x-k.page-header>
        <div data-k-bench class="k-shelf-bench">
            @include('admin-views.deal.partials._featured-shelf')
            <form action="{{ route('admin.deal.update-data',[$deal['id']]) }}" method="post" enctype="multipart/form-data"
                  class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate>
                @csrf
                @include('admin-views.deal.partials._featured-fields')
                <x-k.save>
                    <button type="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary px-4">{{ translate('save') }}</button>
                </x-k.save>
            </form>
        </div>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/deal.js') }}"></script>
@endpush
