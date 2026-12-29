@extends('layouts.admin.app')

@php
    $name = $attribute->translations->where('key', 'name')->firstWhere('locale', getDefaultLanguage())?->value ?: $attribute['name'];
    $readIn = collect($language)->first(fn ($lang) => $lang === getDefaultLanguage()) ?? $defaultLanguage;
    $offered = $values->filter(fn ($value) => $value->is_active)->unique(fn ($value) => $value->label ?: $value->value)->take(9)->values();
@endphp
@section('title', translate('change_the_attribute') . ': ' . $name)

@section('content')
    <x-k.area name="catalogue" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$name" :back="route('admin.attribute.view')" :backLabel="translate('product_Attribute_Setup')" />
        <x-k.bench>
            <form action="{{ route('admin.attribute.update', [$attribute['id']]) }}" method="post" data-k-asks-first
                  class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate">
                @csrf
                <x-k.part :title="translate('its_name_in_every_language')">
                    <div class="k-part__fields">@include('admin-views.attribute.partials._names')</div>
                </x-k.part>
                <x-k.save>
                    <button type="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary px-4">{{ translate('save_Changes') }}</button>
                </x-k.save>
            </form>
            @if ($asksForValues)
                <section class="k-pane k-trait-values">
                    <h2>{{ translate('its_values') }}: <b class="k-num">{{ $values->count() }}</b></h2>
                    <a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('admin.attribute.option-values.index', ['attribute' => $attribute['id']]) }}">{{ translate($values->isEmpty() ? 'write_its_values' : 'change_its_values') }}</a>
                    @if ($values->isEmpty())
                        <p>{{ translate('no_value_is_recorded_yet_so_the_product_forms_show_the_field_they_always_showed') }}</p>
                    @else
                        <div class="k-strips">@foreach ($values as $value)@include('admin-views.attribute.partials._strip') @endforeach</div>
                    @endif
                </section>
            @endif
            <x-slot:side>
                <x-k.look class="k-buying">
                    <div class="k-buying__goods" aria-hidden="true"><x-k.scene name="bottle_full" :height="168" /></div>
                    <div class="k-buying__asks" aria-hidden="true">
                        <strong data-k-mirror="name-{{ $readIn }}" data-k-empty="{{ $attribute->getRawOriginal('name') }}" dir="auto"></strong>
                        <div>
                            @forelse ($offered as $value)<bdi>{{ $value->label ?: $value->value }}</bdi>@empty<i></i><i></i><i></i>@endforelse
                        </div>
                    </div>
                    <p class="k-buying__use">{{ translate('products_that_are_chosen_by_it') }}: <b class="k-num">{{ number_format($used[$attribute['id']] ?? 0) }}</b></p>
                </x-k.look>
            </x-slot:side>
        </x-k.bench>
    </div>
@endsection
