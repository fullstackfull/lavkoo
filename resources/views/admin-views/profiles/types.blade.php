@extends('layouts.admin.app')

@section('title', translate('types_and_their_names'))

@section('content')
    <x-k.area name="people" />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('types_and_their_names')" :subtitle="translate('a_type_says_what_somebody_is_called_and_gives_no_rights')" />
        @include('admin-views.profiles._head', ['at' => 'types'])
        @foreach ($types as $type)
            <details class="k-pane k-people__type" id="type-{{ $type->id }}">
                <summary>
                    <b>{{ $names->of($type, 'many') }}</b>
                    <small dir="ltr">/{{ $type->prefix }}</small>
                    <span class="k-note">{{ translate('profiles') }}: <span class="k-num">{{ $counts[$type->id] ?? 0 }}</span></span>
                    <span @class(['k-people__state', 'is-shown' => $type->is_active])>{{ $type->is_active ? translate('this_type_is_on') : translate('this_type_is_off') }}</span>
                    <x-k.icon name="chevron-down" :size="16" />
                </summary>
                <form method="post" action="{{ route('admin.profiles.types.update', $type) }}">
                    @csrf
                    <x-k.line :label="translate('this_type_is_shown_in_the_shop')" :for="'on-' . $type->id" kind="switch">
                        <input type="hidden" name="is_active" value="0">
                        <label class="switcher"><input class="switcher_input" type="checkbox" id="on-{{ $type->id }}" name="is_active" value="1" @checked($type->is_active)><span class="switcher_control"></span></label>
                    </x-k.line>
                    <x-k.line :label="translate('place_in_the_list')" :for="'sort-' . $type->id" kind="middle"><input class="form-control" type="number" id="sort-{{ $type->id }}" name="sort" value="{{ $type->sort }}"></x-k.line>
                    @include('admin-views.profiles._languages', ['group' => 'type-' . $type->id])
                    <div class="tab-content">
                        @foreach ($languages as $lang)
                            <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }} k-people__names" id="type-{{ $type->id }}-{{ $lang }}" role="tabpanel" aria-labelledby="type-{{ $type->id }}-{{ $lang }}-link">
                                @foreach ([['one', 'any', translate('one_of_them')], ['one', 'f', translate('one_woman')], ['one', 'm', translate('one_man')], ['many', 'any', translate('all_of_them')], ['list_title', 'any', translate('title_of_the_list_page')], ['list_text', 'any', translate('text_of_the_list_page')]] as [$place, $form, $label])
                                    <x-k.field :label="$label" :for="'w-' . $type->id . $lang . $place . $form"><input class="form-control" type="text" id="w-{{ $type->id . $lang . $place . $form }}" name="words[{{ $lang }}][{{ $place }}][{{ $form }}]" maxlength="{{ \App\Services\Profiles\ProfileNames::PLACES[$place] }}" dir="auto" value="{{ $written["$type->id.$lang.$place.$form"] ?? '' }}" @if ($lang === getDefaultLanguage()) placeholder="{{ $names->of($type, $place, $form === 'any' ? null : $form) }}" @endif></x-k.field>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                    <p class="k-note">{{ translate('left_empty_the_word_of_the_platform_stands') }}</p>
                    <div class="k-people__do">
                        <a class="k-btn k-btn--ghost" href="{{ route('admin.profiles.settings.show', ['step' => 'type', 'id' => $type->id]) }}"><x-k.icon name="palette" :size="16" /> {{ translate('look_and_settings') }}</a>
                        <button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button>
                    </div>
                </form>
            </details>
        @endforeach
    </div>
@endsection
