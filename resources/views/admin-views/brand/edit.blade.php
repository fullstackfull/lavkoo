@extends('layouts.admin.app')

@php $name = $brand->translations->where('key', 'name')->firstWhere('locale', getDefaultLanguage())?->value ?? $brand->getRawOriginal('name'); @endphp
@section('title', translate('edit_the_brand') . ': ' . $name)

@section('content')
    <x-k.area name="catalogue" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$name" :back="route('admin.brand.list')" :backLabel="translate('brand_setup')" />
        <x-k.bench>
            <form action="{{ route('admin.brand.update', [$brand['id']]) }}" method="post" enctype="multipart/form-data" data-k-asks-first
                  class="k-pane k-sheet brand-setup-form form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate">
                @csrf
                @include('admin-views.brand.partials._fields')
                <x-k.save>
                    <button type="reset" id="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary px-4">{{ translate('save_Changes') }}</button>
                </x-k.save>
            </form>
            <x-slot:side>@include('admin-views.brand.partials._stage')</x-slot:side>
        </x-k.bench>
    </div>
@endsection
