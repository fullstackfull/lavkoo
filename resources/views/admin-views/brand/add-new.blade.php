@extends('layouts.admin.app')

@section('title', translate('add_new_brand'))

@section('content')
    <x-k.area name="catalogue" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('add_new_brand')" :back="route('admin.brand.list')" :backLabel="translate('brand_setup')" />
        <x-k.bench>
            <form action="{{ route('admin.brand.add-new') }}" method="post" enctype="multipart/form-data" data-k-asks-first
                  class="k-pane k-sheet brand-setup-form form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate">
                @csrf
                @include('admin-views.brand.partials._fields', ['brand' => null])
                <x-k.save :making="true">
                    <button type="reset" id="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary px-4">{{ translate('add_the_brand') }}</button>
                </x-k.save>
            </form>
            <x-slot:side>@include('admin-views.brand.partials._stage', ['brand' => null])</x-slot:side>
        </x-k.bench>
    </div>
@endsection
