@props([
    'action',
    'name' => 'message',        // of the field of the words
    'placeholder',
    'limit' => null,            // how many letters are taken
    'pictures' => null,         // ['guide' => …, 'accept' => …, 'label' => …]
    'papers' => null,           // the same for files that are not pictures
    'emoji' => false,
])
{{-- Where the answer is written: one field that grows with the words, and what is sent along lies above it until it goes. areas/talk.js sends it without leaving the page. The slot takes the fields nobody sees. --}}
@php
    $emojiWords = $emoji ? [
        'categories.smileys-emotion' => translate('emoji_smileys_emotion'),
        'categories.people-body' => translate('emoji_people_body'),
        'categories.animals-nature' => translate('emoji_animals_nature'),
        'categories.food-drink' => translate('emoji_food_drink'),
        'categories.activities' => translate('emoji_activities'),
        'categories.travel-places' => translate('emoji_travel_places'),
        'categories.objects' => translate('emoji_objects'),
        'categories.symbols' => translate('emoji_symbols'),
        'categories.flags' => translate('emoji_flags'),
        'categories.recents' => translate('emoji_recents'),
        'recents.none' => translate('emoji_none'),
    ] : [];
@endphp
<form {{ $attributes->merge(['class' => 'k-answer']) }} action="{{ $action }}" method="post" enctype="multipart/form-data" novalidate data-k-answer
      data-k-too-large="{{ translate('this_file_is_too_large') }}" data-k-not-sent="{{ translate('the_message_was_not_sent') }}"
      data-k-picture-sent="{{ translate('sent_a_picture') }}" data-k-file-sent="{{ translate('sent_a_file') }}">
    @csrf
    {{ $slot }}
    <ul class="k-answer__along" data-k-along hidden></ul>
    <template><li><span></span><bdi></bdi><button type="button" aria-label="{{ translate('leave_this_file_out') }}"><x-k.icon name="close" :size="14" /></button></li></template>
    <label class="k-answer__words">
        <span class="visually-hidden">{{ $placeholder }}</span>
        <textarea id="msgInputValue" name="{{ $name }}" rows="1" placeholder="{{ $placeholder }}" @if ($limit) maxlength="{{ $limit }}" data-maxlength="{{ $limit }}" @endif></textarea>
    </label>
    <div class="k-answer__with">
        @if ($pictures)
            <label class="k-answer__tool" title="{{ $pictures['label'] }}">
                <x-k.icon name="image" :size="20" /><span class="visually-hidden">{{ $pictures['label'] }}</span>
                <input type="file" id="select-media" name="media[]" multiple data-picture="{{ $pictures['guide'] }}" data-max-size="{{ getFileUploadMaxSize() }}" accept="{{ $pictures['accept'] }}">
            </label>
        @endif
        @if ($papers)
            <label class="k-answer__tool" title="{{ $papers['label'] }}">
                <x-k.icon name="file" :size="20" /><span class="visually-hidden">{{ $papers['label'] }}</span>
                <input type="file" id="select-file" name="file[]" multiple data-picture="{{ $papers['guide'] }}" data-max-size="{{ getFileUploadMaxSize(type: 'file') }}" accept="{{ $papers['accept'] }}">
            </label>
        @endif
        @if ($emoji)<button type="button" class="k-answer__tool" id="trigger" data-k-emoji='@json($emojiWords)' title="{{ translate('choose_an_emoji') }}" aria-label="{{ translate('choose_an_emoji') }}"><x-k.icon name="smile" :size="20" /></button>@endif
        @if ($limit)<span class="k-answer__left k-num" data-k-left aria-hidden="true">{{ $limit }}</span>@endif
        <button type="submit" class="k-answer__send" id="msgSendBtn" disabled><x-k.icon name="send" :size="18" directional /> <span>{{ translate('send') }}</span></button>
    </div>
    <span class="k-answer__goes" aria-hidden="true"><i></i></span>
</form>
{{-- One field says beside itself what fits it; what fits two of them is folded, and opens when a file is chosen. --}}
@if ($pictures && $papers)
    <details class="k-answer__guide" data-k-guide>
        <summary>{{ translate('what_can_be_sent') }} <x-k.icon name="chevron-down" :size="14" /></summary>
        <x-media-guide :for="$pictures['guide']" />
        <x-media-guide :for="$papers['guide']" />
    </details>
@elseif ($pictures || $papers)
    <div class="k-answer__guide"><x-media-guide :for="($pictures ?? $papers)['guide']" /></div>
@endif
