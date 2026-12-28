{{-- What a market is called and where its pages are. $market is what is on record, empty for a new one. --}}
<div class="k-askings">
    <x-k.field :label="translate('name_of_the_market')" name="name" required>
        <input class="form-control" id="name" name="name" required maxlength="100" value="{{ old('name', $market['name'] ?? '') }}">
    </x-k.field>
    <x-k.field :label="translate('path_of_its_pages')" name="path" required :hint="translate('two_small_letters_which_may_be_followed_by_a_dash_and_a_word')">
        <input class="form-control" id="path" name="path" required maxlength="32" dir="ltr" placeholder="eg" value="{{ old('path', $market['path'] ?? '') }}">
    </x-k.field>
    @foreach ($languages as $locale => $language)
        <x-k.field :label="translate('name_in_the_language') . ' ' . $language" :for="'names-' . $locale">
            <input class="form-control" id="names-{{ $locale }}" name="names[{{ $locale }}]" maxlength="100" dir="auto" value="{{ old('names.' . $locale, $market['names'][$locale] ?? '') }}">
        </x-k.field>
    @endforeach
</div>
