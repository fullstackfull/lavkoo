{{-- What a profile says, in every language of the shop. Pass $languages, and $profile (null for a new one). --}}
@php $__first = $languages[0]; @endphp
@include('admin-views.profiles._languages', ['group' => 'said'])
<div class="tab-content">
    @foreach ($languages as $lang)
        @php
            $__said = fn (string $field): string => (string) old("words.$lang.$field", $lang === $__first ? $profile?->getRawOriginal($field) : $profile?->translations->where('locale', $lang)->firstWhere('key', $field)?->value);
        @endphp
        <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }} k-people__words" id="said-{{ $lang }}" role="tabpanel" aria-labelledby="said-{{ $lang }}-link">
            <x-k.field :label="translate('name')" :for="'name-' . $lang" :hint="$profile?->shop && $loop->first ? translate('left_empty_it_is_the_name_of_the_shop') : ($loop->first ? null : translate('left_empty_it_is_read_in_the_first_language'))" :error="$errors->first('words.' . $lang . '.name') ?: null">
                <input class="form-control" type="text" id="name-{{ $lang }}" name="words[{{ $lang }}][name]" maxlength="120" dir="auto" value="{{ $__said('name') }}">
            </x-k.field>
            <x-k.field :label="translate('the_short_line')" :for="'headline-' . $lang" :hint="translate('one_line_that_says_what_they_are_known_for')">
                <input class="form-control" type="text" id="headline-{{ $lang }}" name="words[{{ $lang }}][headline]" maxlength="160" dir="auto" value="{{ $__said('headline') }}">
            </x-k.field>
            <x-k.field :label="translate('the_words_about_them')" :for="'about-' . $lang">
                <textarea class="form-control" id="about-{{ $lang }}" name="words[{{ $lang }}][about]" rows="4" maxlength="3000" dir="auto">{{ $__said('about') }}</textarea>
            </x-k.field>
        </div>
    @endforeach
</div>
