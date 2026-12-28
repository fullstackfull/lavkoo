@extends('layouts.admin.app')

@php $name = $attribute->translations->where('key', 'name')->firstWhere('locale', getDefaultLanguage())?->value ?: $attribute['name']; @endphp
@section('title', translate('change_the_attribute') . ': ' . $name)

@section('content')
    <x-k.area name="catalogue" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$name" :back="route('admin.attribute.view')" :backLabel="translate('product_Attribute_Setup')" />
        <div class="k-one-trait">
            <form action="{{ route('admin.attribute.update', [$attribute['id']]) }}" method="post" data-k-asks-first
                  class="k-pane k-one-trait__name form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate">
                @csrf
                <h2>{{ translate('its_name_in_every_language') }}</h2>
                @include('admin-views.attribute.partials._names')
                <x-k.save>
                    <button type="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary px-4">{{ translate('update') }}</button>
                </x-k.save>
            </form>
            <aside class="k-one-trait__use">
                <p>{{ translate('products_that_are_chosen_by_it') }}</p>
                <b class="k-num">{{ number_format($used[$attribute['id']] ?? 0) }}</b>
                @if ($asksForValues)
                    <h2>{{ translate('its_values') }}</h2>
                    <div class="k-strips">
                        @foreach ($values as $value)@include('admin-views.attribute.partials._strip') @endforeach
                        <a class="k-strip k-strip--more" href="{{ route('admin.attribute.option-values.index', ['attribute' => $attribute['id']]) }}">{{ translate($values->isEmpty() ? 'write_its_values' : 'change_its_values') }}</a>
                    </div>
                @endif
            </aside>
        </div>
    </div>
@endsection
