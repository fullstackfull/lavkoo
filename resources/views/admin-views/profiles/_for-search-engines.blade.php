{{-- The words and the picture a page has for search engines and for whoever is sent its address. Pass $profile and $languages. --}}
@php
    $__first = $languages[0];
    $__picture = $profile->search_picture_full_url;
@endphp
@include('admin-views.profiles._languages', ['group' => 'found'])
<div class="tab-content">
    @foreach ($languages as $lang)
        @php $__said = fn (string $field): string => (string) old("words.$lang.$field", $lang === $__first ? $profile->getAttribute($field) : $profile->translations->where('locale', $lang)->firstWhere('key', $field)?->value); @endphp
        <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }} k-people__words" id="found-{{ $lang }}" role="tabpanel" aria-labelledby="found-{{ $lang }}-link">
            <x-k.field :label="translate('title_in_the_results')" :for="'search-title-' . $lang">
                <input class="form-control" type="text" id="search-title-{{ $lang }}" name="words[{{ $lang }}][search_title]" maxlength="120" dir="auto" placeholder="{{ $card['name'] }}" value="{{ $__said('search_title') }}">
            </x-k.field>
            <x-k.field :label="translate('sentence_beneath_the_title')" :for="'search-text-' . $lang">
                <textarea class="form-control" id="search-text-{{ $lang }}" name="words[{{ $lang }}][search_text]" rows="2" maxlength="320" dir="auto" placeholder="{{ $card['headline'] }}">{{ $__said('search_text') }}</textarea>
            </x-k.field>
        </div>
    @endforeach
</div>
<div class="k-people__pictures">
    <div>
        <span class="k-field__label">{{ translate('picture_shown_when_the_page_is_shared') }}</span>
        <x-k.drop shape="1.91/1" for="search_picture" :src="$profile->search_picture && is_array($__picture) ? $__picture['path'] : ''">
            <input type="file" data-picture="profile_shared" class="upload-file__input single_file_input" id="search_picture" name="search_picture" accept=".jpg,.jpeg,.png,.webp" data-max-size="{{ getFileUploadMaxSize() }}">
        </x-k.drop>
        <x-media-guide for="profile_shared" />
        @if ($profile->search_picture)<label class="k-people__without"><input type="checkbox" name="without_search_picture" value="1"> {{ translate('take_this_picture_away') }}</label>@endif
    </div>
</div>
