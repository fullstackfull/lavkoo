@extends('layouts.admin.app')

@php
    use App\Models\ProductFact;

    $title = $fact ? $fact->told() : translate('a_new_field');
    $readIn = in_array(getDefaultLanguage(), $languages, true) ? getDefaultLanguage() : $languages[0];
    $hasChoices = old('kind', $fact->kind ?? ProductFact::WORDS) === ProductFact::CHOICES;
    $chosenDepartments = old('category_ids', $fact->category_ids ?? []);
    $choices = old('choices', $fact?->choices->pluck('names', 'id')->all() ?? []);
@endphp
@section('title', $title)

@section('content')
    <x-k.area name="catalogue" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$title" :back="route('admin.product-facts.index')" :backLabel="translate('what_products_tell')" />
        <x-k.bench>
            <form action="{{ $fact ? route('admin.product-facts.update', ['fact' => $fact->id]) : route('admin.product-facts.store') }}" method="post" class="k-pane k-sheet" data-k-asks-first data-k-fact>
                @csrf
                <x-k.part :title="translate('its_name_in_every_language')">
                    <div class="k-part__fields">
                        <div class="k-names">
                            @foreach ($languages as $language)
                                <x-k.field :label="languageNameForItsReaders(code: $language, name: ucfirst(getLanguageName($language)))" :for="'name-' . $language" :required="$loop->first" :error="$loop->first ? $errors->first('names') : null">
                                    <input type="text" name="names[{{ $language }}]" id="name-{{ $language }}" class="form-control" maxlength="120" dir="auto" autocomplete="off" @required($loop->first) data-required-msg="{{ translate('write_its_name') }}"
                                           value="{{ old('names.' . $language, $fact->names[$language] ?? '') }}">
                                </x-k.field>
                            @endforeach
                        </div>
                    </div>
                </x-k.part>

                <x-k.part :title="translate('how_it_is_filled_in')">
                    @if (!$fact)
                        <div class="k-part__fields">
                            <x-k.choose for="kind" :label="translate('how_it_is_filled_in')">
                                <x-k.choice :value="ProductFact::WORDS" scene="receipt" :more="translate('ingredients_or_how_to_use_written_for_each_product')">{{ translate('a_text_of_its_own') }}</x-k.choice>
                                <x-k.choice :value="ProductFact::CHOICES" scene="shelf" :more="translate('skin_type_or_scent_picked_from_your_list')">{{ translate('picked_from_a_list') }}</x-k.choice>
                            </x-k.choose>
                            <select name="kind" id="kind" class="form-control">
                                <option value="{{ ProductFact::WORDS }}" @selected(!$hasChoices)>{{ translate('a_text_of_its_own') }}</option>
                                <option value="{{ ProductFact::CHOICES }}" @selected($hasChoices)>{{ translate('picked_from_a_list') }}</option>
                            </select>
                        </div>
                    @endif
                    @if (!$fact || $hasChoices)
                        <div class="k-part__fields" data-k-fact-choices @if (!$hasChoices) hidden @endif>
                            <div class="k-picks" data-k-picks>
                                @foreach ($choices as $id => $names)@include('admin-views.product-facts.partials._choice', ['key' => $id, 'names' => $names])@endforeach
                                @foreach ($choices === [] ? range(1, 3) : [1] as $place)@include('admin-views.product-facts.partials._choice', ['key' => 'new-' . $place, 'names' => []])@endforeach
                            </div>
                            <button type="button" class="k-btn k-btn--secondary k-btn--sm mt-3" data-k-pick-more><x-k.icon name="plus" :size="15" />{{ translate('one_more_choice') }}</button>
                            @if ($fact)<p class="k-field__hint mt-2">{{ translate('a_choice_left_empty_is_taken_away_from_the_products_too') }}</p>@endif
                            <template>@include('admin-views.product-facts.partials._choice', ['key' => '__key__', 'names' => []])</template>
                        </div>
                    @else
                        <p class="k-part__lead">{{ translate('a_text_of_its_own') }}</p>
                    @endif
                </x-k.part>

                <x-k.part :title="translate('where_it_is_asked_for')">
                    <x-k.line :label="translate('categories')" for="category_ids" :hint="translate('leave_it_empty_for_all_categories')" kind="whole">
                        <select class="custom-select multiple-select2" name="category_ids[]" id="category_ids" multiple="multiple" data-placeholder="{{ translate('all_categories') }}">
                            @foreach ($departments as $department)
                                <option value="{{ $department->id }}" @selected(in_array($department->id, $chosenDepartments))>{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </x-k.line>
                    @if (!$fact || $hasChoices)
                        <x-k.line :label="translate('customers_filter_by_it')" for="may_narrow" kind="switch" data-k-fact-choices :hidden="!$hasChoices" :hint="translate('shown_among_the_filters_when_more_filters_is_on')">
                            <label class="switcher"><input type="checkbox" class="switcher_input" name="may_narrow" id="may_narrow" value="1" @checked(old('may_narrow', $fact->may_narrow ?? true))><span class="switcher_control"></span></label>
                        </x-k.line>
                    @endif
                    <x-k.line :label="translate('in_use')" for="is_on" kind="switch">
                        <label class="switcher"><input type="checkbox" class="switcher_input" name="is_on" id="is_on" value="1" @checked(old('is_on', $fact->is_on ?? true))><span class="switcher_control"></span></label>
                    </x-k.line>
                    <x-k.line :label="translate('place_in_the_row')" for="place" kind="middle">
                        <input type="number" class="form-control" name="place" id="place" min="0" max="65535" inputmode="numeric" value="{{ old('place', $fact->place ?? 0) }}">
                    </x-k.line>
                </x-k.part>

                <x-k.save>
                    <button type="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary px-4">{{ translate('save') }}</button>
                </x-k.save>
            </form>
            <x-slot:side>
                <x-k.look class="k-buying">
                    <div class="k-buying__goods" aria-hidden="true"><x-k.scene name="bottle_full" :height="168" /></div>
                    <div class="k-buying__asks" aria-hidden="true">
                        <strong data-k-mirror="name-{{ $readIn }}" data-k-empty="{{ translate('skin_type') }}"></strong>
                        <div data-k-fact-look>@forelse (array_slice($choices, 0, 9, true) as $names)<bdi>{{ $names[$readIn] ?? reset($names) }}</bdi>@empty<i></i><i></i><i></i>@endforelse</div>
                    </div>
                    <p class="k-buying__use">{{ translate('it_stands_on_the_page_of_a_product_and_in_the_app') }}</p>
                </x-k.look>
            </x-slot:side>
        </x-k.bench>
    </div>
@endsection
