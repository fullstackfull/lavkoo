@php
    use App\Utils\Helpers;
@endphp
{{-- The languages of the texts; notification.js shows the sheets (.xx-form) of the one that is touched. --}}
<x-k.languages class="lang_tab" :label="translate('the_text_in')">
    @foreach (json_decode($language) as $lang)
        <a class="nav-link {{ $lang == $shownLanguage ? 'active' : '' }} lang-link" id="{{ $lang }}-link" href="javascript:" role="tab" aria-selected="{{ $lang == $shownLanguage ? 'true' : 'false' }}">{{ languageNameForItsReaders(code: $lang, name: ucfirst(Helpers::get_language_name($lang))) }}</a>
    @endforeach
</x-k.languages>
