{{-- Stories stand in niches with a ring round them. One opens over the page and goes on to the next by itself; the lines above it show the time, a press holds it, the arrow keys and a
     swipe lead on in the direction the page is read, and it stands still for whoever asked for less movement. --}}
@php
    $__stories = array_values(array_filter(array_map(static fn (array $story): array => $story['settings'] ?? [], $rawBlocks), static fn (array $story): bool => !empty($story['image']) || !empty($story['video'])));
@endphp
@if (count($__stories))
    @include('theme-sections.partials.heading')
    <div class="ml-stories ml-stories--{{ $s['style'] ?? 'bubbles' }} ml-reveal">
        @foreach ($__stories as $story)
            <button type="button" class="ml-story-dot" data-ml-story="{{ $loop->index }}" aria-haspopup="dialog" @if (empty($story['title'])) aria-label="{{ translate('open_the_story') }} {{ $loop->iteration }}" @endif>
                <span class="ml-story-dot__ring"><span>
                    @if (empty($story['image']) && empty($story['image_mobile']))
                        <video src="{{ $story['video'] }}#t=0.5" preload="metadata" muted playsinline tabindex="-1" aria-hidden="true"></video>
                    @else
                        @include('theme-sections.partials.picture', ['card' => $story, 'section' => $s, 'placeholder' => $__placeholder])
                    @endif
                    @if (!empty($story['video']))<x-lk.icon name="play" />@endif
                </span></span>
                @if (!empty($story['title']))<small>{{ $story['title'] }}</small>@endif
            </button>
        @endforeach
    </div>

    <dialog class="ml-story-viewer" aria-label="{{ $s['title'] ?: translate('stories') }}">
        <div class="ml-story-viewer__stage">
            <div class="ml-story-viewer__time" aria-hidden="true">@foreach ($__stories as $story)<i></i>@endforeach</div>
            @foreach ($__stories as $story)
                <figure class="ml-story-slide" data-ml-story-slide="{{ $loop->index }}" hidden>
                    @if (!empty($story['video']))
                        <video src="{{ $story['video'] }}" preload="none" playsinline muted></video>
                    @else
                        @include('theme-sections.partials.picture', ['card' => $story, 'section' => $s])
                    @endif
                    @if (!empty($story['title']) || !empty($story['link']))
                        <figcaption>
                            @if (!empty($story['title']))<b>{{ $story['title'] }}</b>@endif
                            @if (!empty($story['link']))<a class="ml-btn" href="{{ $story['link'] }}">{{ ($story['button_text'] ?? '') ?: translate('shop_now') }}<x-lk.icon name="arrow-end" directional /></a>@endif
                        </figcaption>
                    @endif
                </figure>
            @endforeach
            <div class="ml-story-viewer__do">
                <button type="button" class="ml-story-viewer__hold" data-hold="{{ translate('stop_the_movement') }}" data-go="{{ translate('let_it_move_again') }}" aria-label="{{ translate('stop_the_movement') }}"><x-lk.icon name="pause" /><x-lk.icon name="play" /></button>
                <button type="button" class="ml-story-viewer__close" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
            </div>
        </div>
        <button type="button" class="ml-story-viewer__turn is-back" aria-label="{{ translate('previous') }}"><x-lk.icon name="chevron-start" directional /></button>
        <button type="button" class="ml-story-viewer__turn is-on" aria-label="{{ translate('next') }}"><x-lk.icon name="chevron-end" directional /></button>
    </dialog>
@endif
