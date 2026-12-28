{{-- One letter of the pile: whose it is, when it came and how it begins. Expects `chatting`, `person`, `isHere`, `isAnswered` and `unread`. --}}
@php
    use App\Services\Support\WhatWasSaid;
    use Illuminate\Support\Str;

    $name = trim("{$person['f_name']} {$person['l_name']}");
    $many = $unread[$person['id']] ?? 0;
    $at = $chatting['created_at'];
@endphp
<li @class(['k-parley__one', 'is-here' => $isHere, 'is-new' => $many])>
    <button type="button" data-user-id="{{ $person['id'] }}" @if ($isHere) aria-current="true" @endif>
        <x-k.avatar class="k-face" :name="$name" :src="data_get($person->image_full_url, 'status') == 200 ? getStorageImages(path: $person->image_full_url, type: 'backend-profile') : null" />
        <span class="k-parley__name"><b><bdi>{{ $name }}</bdi></b>@if ($at)<time datetime="{{ $at->toIso8601String() }}" title="{{ dateForItsReaders($at, 'j F Y, g:i A') }}">{{ dateForItsReaders($at, $at->isToday() ? 'g:i A' : ($at->isCurrentYear() ? 'j M' : 'j M Y')) }}</time>@endif</span>
        <span class="k-parley__first"><i data-k-ours @unless ($isAnswered) hidden @endunless><x-k.icon name="check" :size="14" :label="translate('our_answer')" /></i><span dir="auto">{{ Str::limit(WhatWasSaid::inOneLine(message: $chatting), 110) }}</span></span>
        @if ($many)<span class="k-parley__many"><span class="visually-hidden">{{ translate('messages_not_read') }}</span> {{ number_format($many) }}</span>@endif
        <span class="visually-hidden">{{ $person['country_code'] }}{{ $person['phone'] }}</span>
    </button>
</li>
