{{-- The name of an attribute in every language beside each other: it is one word, so no language hides behind a tab. Pass $attribute (null for a new one), $language and $defaultLanguage. --}}
@php $told = $attribute ? $attribute['translations']->where('key', 'name')->pluck('value', 'locale') : collect(); @endphp
<div class="k-names">
    @foreach ($language as $lang)
        <x-k.field :label="languageNameForItsReaders(code: $lang, name: ucfirst(getLanguageName($lang)))" :for="'name-' . $lang" :required="$lang == $defaultLanguage">
            <input type="text" name="name[]" id="name-{{ $lang }}" class="form-control attribute-name-input" data-lang="{{ $lang }}" dir="auto" autocomplete="off"
                   data-required-msg="{{ translate('Attribute_name_is_required') }}" placeholder="{{ \App\Services\Localization\LanguageOfAFolder::isArabic($lang) ? 'المقاس' : 'Size' }}"
                   value="{{ old('name.' . $loop->index, $attribute ? $told[$lang] ?? ($lang == $defaultLanguage ? $attribute->getRawOriginal('name') : '') : '') }}" {{ $lang == $defaultLanguage ? 'required' : '' }}>
        </x-k.field>
        <input type="hidden" name="lang[]" value="{{ $lang }}">
    @endforeach
</div>
