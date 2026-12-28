@extends('layouts.admin.app')

@section('title', translate('Flash_Deal_Add'))

@section('content')
    <x-k.area name="deals" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Flash_Deal_Add')" :subtitle="translate('it_stays_switched_off_until_you_switch_it_on_in_the_list')" :back="route('admin.deal.flash')" :backLabel="translate('flash_deals')" />
        <x-k.bench>
            <form action="{{ route('admin.deal.flash') }}" method="post" enctype="multipart/form-data"
                  class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate>
                @csrf
                @include('admin-views.deal.partials._flash-fields', ['deal' => null])
                <x-k.save :making="true">
                    <button type="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary px-4">{{ translate('add_the_deal') }}</button>
                </x-k.save>
            </form>
            <x-slot:side>@include('admin-views.deal.partials._flash-poster', ['deal' => null])</x-slot:side>
        </x-k.bench>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/deal.js') }}"></script>
@endpush
