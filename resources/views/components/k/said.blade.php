@props([
    'days',                 // what App\Services\Support\WhatWasSaid answers
    'face',                 // the picture of the other side
    'name',                 // and what they are called
    'id' => 'said',         // two conversations on one page need two names
])
{{-- What was said, day by day, the last word at the foot. The words of the other side stand at the start beside their face, the shop's own at the end. Pictures and films open in one gallery.
     Drawn by areas/talk.scss, moved by areas/talk.js. --}}
@php $seen = []; @endphp
<div {{ $attributes->merge(['class' => 'k-said-days']) }}>
    @foreach ($days as $day)
        <section class="k-said-day">
            @if ($day['day'])
                <h3><time datetime="{{ $day['day']->toDateString() }}">{{ $day['day']->isToday() ? translate('today') : ($day['day']->isYesterday() ? translate('yesterday') : dateForItsReaders($day['day'], $day['day']->isCurrentYear() ? 'l j F' : 'l j F Y')) }}</time></h3>
            @endif
            <ol>
                @foreach ($day['turns'] as $turn)
                    <li class="k-spoke {{ $turn['isOurs'] ? 'is-ours' : 'is-theirs' }}">
                        @unless ($turn['isOurs'])<x-k.avatar class="k-spoke__face" :src="$face" :name="$name" />@endunless
                        <span class="visually-hidden">{{ $turn['isOurs'] ? translate('our_answer') : $name }}</span>
                        <div class="k-spoke__said">
                            @foreach ($turn['said'] as $message)
                                @if ($message['pictures'])
                                    <div class="k-spoke__pictures" data-k-many="{{ min(count($message['pictures']), 4) }}">
                                        @foreach ($message['pictures'] as $picture)
                                            @php $seen[] = $picture; @endphp
                                            <button type="button" data-bs-toggle="modal" data-bs-target="#{{ $id }}-pictures" data-toggle="modal" data-target="#{{ $id }}-pictures" data-index="{{ count($seen) - 1 }}" data-k-src="{{ $picture['src'] }}" @if ($loop->index > 3) hidden @endif
                                                    aria-label="{{ $picture['type'] === 'video' ? translate('play_the_video') : translate('view') }}">
                                                @if ($picture['type'] === 'video')
                                                    <video src="{{ $picture['src'] }}#t=0.1" preload="metadata" muted playsinline tabindex="-1"></video><i><x-k.icon name="play" :size="20" /></i>
                                                @else
                                                    <img src="{{ $picture['src'] }}" alt="" loading="lazy">
                                                @endif
                                                @if ($loop->index === 3 && $loop->count > 4)<b class="k-num" dir="ltr">+{{ $loop->count - 3 }}</b>@endif
                                            </button>
                                        @endforeach
                                        @if (count($message['pictures']) > 1)
                                            <button type="button" class="k-spoke__keep" data-k-keep-all><x-k.icon name="download" :size="15" /> {{ translate('download_all_of_them') }}</button>
                                        @endif
                                    </div>
                                @endif
                                @foreach ($message['papers'] as $paper)
                                    <a class="k-spoke__paper" @if ($paper['path']) href="{{ $paper['path'] }}" target="_blank" rel="noopener" download @endif>
                                        <span dir="ltr">{{ $paper['ending'] ?: '?' }}</span>
                                        <bdi>{{ $paper['name'] }}</bdi>
                                        @if ($paper['size'])<small dir="ltr">{{ $paper['size'] }}</small>@endif
                                        @if ($paper['path'])<x-k.icon name="download" :size="17" />@endif
                                    </a>
                                @endforeach
                                @if ($message['text'] !== '')<p dir="auto">{{ $message['text'] }}</p>@endif
                            @endforeach
                        </div>
                        @if ($turn['at'])<time class="k-spoke__at" datetime="{{ $turn['at']->toIso8601String() }}">{{ dateForItsReaders($turn['at'], 'g:i A') }}</time>@endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endforeach
</div>
@if ($seen)<x-k.gallery :id="$id . '-pictures'" :name="$name" :pictures="$seen" />@endif
