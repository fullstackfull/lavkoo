{{-- What the deal is called, in every language of the shop. Pass $language, $defaultLanguage, $deal (null for a new one) and $example. --}}
@php
    $toldIn = [];
    foreach ($deal['translations'] ?? [] as $translation) {
        if ($translation->key == 'title') {
            $toldIn[$translation->locale] = $translation->value;
        }
    }
@endphp
<x-k.part :title="translate('what_is_it_called')">
    <div class="k-part__fields">
        <x-k.languages class="lang_tab" :label="translate('the_text_in')">
            @foreach ($language as $lang)
                <a data-bs-toggle="pill" data-bs-target="#{{ $lang }}-form" role="tab" class="nav-link {{ $lang == $defaultLanguage ? 'active' : '' }}" id="{{ $lang }}-link">{{ languageNameForItsReaders(code: $lang, name: ucfirst(getLanguageName($lang))) }}</a>
            @endforeach
        </x-k.languages>
        <div class="tab-content" id="pills-tabContent">
            @foreach ($language as $lang)
                <div class="tab-pane fade {{ $lang == $defaultLanguage ? 'show active' : '' }}" id="{{ $lang }}-form" aria-labelledby="{{ $lang }}-link" role="tabpanel">
                    <div class="k-field form-group">
                        <label class="k-field__label" for="{{ $lang }}-title">{{ translate('title') }}@if ($lang == $defaultLanguage)<span class="k-field__required" aria-hidden="true">*</span>@endif</label>
                        <input type="text" name="title[]" id="{{ $lang }}-title" class="form-control" dir="auto" data-required-msg="{{ translate('Deal_title_is_required') }}"
                               placeholder="{{ translate('ex') }}: {{ $example }}" {{ $lang == $defaultLanguage ? 'required' : '' }}
                               value="{{ $lang == $defaultLanguage ? ($deal['title'] ?? '') : ($toldIn[$lang] ?? '') }}" data-maxlength="100">
                        <div class="d-flex justify-content-end"><x-k.room :most="100" /></div>
                    </div>
                </div>
                <input type="hidden" name="lang[]" value="{{ $lang }}">
            @endforeach
        </div>
    </div>
</x-k.part>
