{{-- The strip of languages. Pass $languages and $group, which tells two strips of one page apart. --}}
@if (count($languages) > 1)
    <x-k.languages :label="translate('the_text_in')">
        @foreach ($languages as $lang)
            <a data-bs-toggle="pill" data-bs-target="#{{ $group }}-{{ $lang }}" href="#{{ $group }}-{{ $lang }}" role="tab" class="nav-link {{ $loop->first ? 'active' : '' }}" id="{{ $group }}-{{ $lang }}-link">{{ languageNameForItsReaders(code: $lang, name: ucfirst(getLanguageName($lang))) }}</a>
        @endforeach
    </x-k.languages>
@endif
