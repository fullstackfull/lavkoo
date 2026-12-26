{{-- What a market is called and where its pages are. $market is what is on record, empty for a new one. --}}
<div class="row g-3">
    <div class="col-md-6">
        <x-k.field :label="translate('name_of_the_market')" name="name" required>
            <input class="form-control" id="name" name="name" required maxlength="100" value="{{ old('name', $market['name'] ?? '') }}">
        </x-k.field>
    </div>
    <div class="col-md-6">
        <x-k.field :label="translate('path_of_its_pages')" name="path" required :hint="translate('two_small_letters_which_may_be_followed_by_a_dash_and_a_word')">
            <input class="form-control" id="path" name="path" required maxlength="32" dir="ltr" placeholder="eg" value="{{ old('path', $market['path'] ?? '') }}">
        </x-k.field>
    </div>
    @foreach ($languages as $locale => $language)
        <div class="col-md-4">
            <x-k.field :label="translate('name_in_the_language') . ' ' . $language" :name="'names-' . $locale">
                <input class="form-control" id="names-{{ $locale }}" name="names[{{ $locale }}]" maxlength="100" value="{{ old('names.' . $locale, $market['names'][$locale] ?? '') }}">
            </x-k.field>
        </div>
    @endforeach
</div>
