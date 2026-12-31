@props(['of' => null, 'fields' => [], 'most' => 191])
{{-- What a row says in the languages beside the first one. `fields` names each field and its label; kept by App\Services\Language\WordsInOtherLanguages. A shop of one language is asked nothing. --}}
@use('App\Services\Language\WordsInOtherLanguages')
@php
    $languages = WordsInOtherLanguages::languages();
    $group = 'said-' . implode('-', array_keys($fields));
    $said = collect($of?->translations)->mapWithKeys(fn ($line): array => [$line->locale . '.' . $line->key => $line->value]);
@endphp
@if ($languages !== [])
    <div {{ $attributes->merge(['class' => 'k-field is-whole']) }}>
        <span class="k-field__label">{{ translate('in_the_other_languages') }}</span>
        @if (count($languages) > 1)
            <x-k.languages :label="translate('the_text_in')">
                @foreach ($languages as $lang)
                    <a data-bs-toggle="pill" data-bs-target="#{{ $group }}-{{ $lang }}" href="#{{ $group }}-{{ $lang }}" role="tab" class="nav-link {{ $loop->first ? 'active' : '' }}" id="{{ $group }}-{{ $lang }}-link">{{ languageNameForItsReaders(code: $lang, name: ucfirst(getLanguageName($lang))) }}</a>
                @endforeach
            </x-k.languages>
        @endif
        <div class="tab-content">
            @foreach ($languages as $lang)
                <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}" id="{{ $group }}-{{ $lang }}" role="tabpanel">
                    <div class="k-fields">
                        @foreach ($fields as $field => $label)
                            <x-k.field :label="$label . ' (' . languageNameForItsReaders(code: $lang, name: ucfirst(getLanguageName($lang))) . ')'" :for="$group . '-' . $lang . '-' . $field" :hint="$loop->first ? translate('left_empty_it_is_read_in_the_first_language') : null">
                                <input type="text" class="form-control" id="{{ $group }}-{{ $lang }}-{{ $field }}" name="{{ WordsInOtherLanguages::FIELD }}[{{ $lang }}][{{ $field }}]" dir="auto" maxlength="{{ $most }}"
                                       value="{{ old(WordsInOtherLanguages::FIELD . ".$lang.$field", $said["$lang.$field"] ?? '') }}">
                            </x-k.field>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
