{{-- One answer of a list in every language beside each other. $key is its number, or any other word for a new one. --}}
<div class="k-names k-picks__one">
    @foreach ($languages as $language)
        <input type="text" name="choices[{{ $key }}][{{ $language }}]" class="form-control" maxlength="120" dir="auto" autocomplete="off" value="{{ $names[$language] ?? '' }}"
               placeholder="{{ languageNameForItsReaders(code: $language, name: ucfirst(getLanguageName($language))) }}" aria-label="{{ translate('one_choice') }}: {{ languageNameForItsReaders(code: $language, name: ucfirst(getLanguageName($language))) }}" @if ($language === $readIn) data-k-pick-read @endif>
    @endforeach
</div>
