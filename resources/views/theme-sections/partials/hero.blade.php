{{-- Hero / full-width carousel. Feeds on the normalized card shape, so it renders theme-builder
     slides and dashboard banners identically. --}}
@php
    $slides = array_values(array_filter($slides ?? [], fn ($slide) => !empty($slide['image']) || !empty($slide['title'])));
    $height = (int) ($settings['height'] ?? 520);
    $zoom = (bool) ($settings['ken_burns'] ?? true);
@endphp

@if (count($slides))
    <div class="ml-hero {{ $zoom ? 'is-zoom' : '' }} ml-reveal" data-ml-slider
         data-autoplay="{{ ($settings['autoplay'] ?? true) ? 1 : 0 }}"
         data-interval="{{ (int) ($settings['interval'] ?? 5000) }}"
         style="min-height:var(--tb-h,{{ $height }}px)">
        <div class="ml-hero__track" style="height:var(--tb-h,{{ $height }}px)">
            @foreach ($slides as $slide)
                @php
                    $overlay = max(0, min(90, (int) ($slide['overlay'] ?? 35))) / 100;
                    $align = in_array($slide['align'] ?? 'start', ['center', 'end'], true) ? $slide['align'] : 'start';
                    $frames = array_slice(array_values(array_filter($slide['images'] ?? [])), 1);
                    $frameTime = max(1500, intdiv((int) ($settings['interval'] ?? 5000), count($frames) + 1));
                    $textColor = ($slide['text_color'] ?? null) ?: '#ffffff';
                @endphp
                <div class="ml-hero__slide {{ $loop->first ? 'is-active' : '' }}" style="height:var(--tb-h,{{ $height }}px)">
                    <div class="ml-hero__media {{ $frames !== [] ? 'is-frames' : '' }}" @if ($frames !== []) data-rotate="{{ $frameTime }}" @endif>
                        @if ($frames === [])
                            @include('theme-sections.partials.picture', ['card' => $slide, 'section' => $settings, 'loading' => $loop->first ? 'eager' : 'lazy', 'opensThePage' => $loop->first && ($index ?? null) === 0])
                        @else
                            <span class="ml-frame is-on">@include('theme-sections.partials.picture', ['card' => $slide, 'section' => $settings, 'loading' => $loop->first ? 'eager' : 'lazy', 'opensThePage' => $loop->first && ($index ?? null) === 0])</span>
                            @foreach ($frames as $frame)
                                <span class="ml-frame">@include('theme-sections.partials.picture', ['card' => ['image' => $frame, 'image_mobile' => null, 'image_dark' => null] + $slide, 'section' => $settings])</span>
                            @endforeach
                        @endif
                    </div>
                    <div class="ml-hero__scrim" style="background:linear-gradient(90deg,rgba(0,0,0,{{ $overlay }}) 0%,rgba(0,0,0,{{ $overlay / 3 }}) 55%,rgba(0,0,0,0) 100%)"></div>
                    @if (!empty($slide['title']) || !empty($slide['subtitle']) || !empty($slide['link']) || !empty($slide['second_link']))
                        <div class="ml-hero__cap is-{{ $align }}" style="color:{{ $textColor }}">
                            @if (!empty($slide['eyebrow']))<span class="ml-eyebrow" style="color:inherit;opacity:.85">{{ $slide['eyebrow'] }}</span>@endif
                            @if (!empty($slide['title']))<h3>{{ $slide['title'] }}</h3>@endif
                            @if (!empty($slide['subtitle']))<p>{{ $slide['subtitle'] }}</p>@endif
                            @if (!empty($slide['second_link']))
                                <div class="lk-hero-links">
                                    @if (!empty($slide['link']))
                                        <a href="{{ $slide['link'] }}" class="ml-btn ml-btn-light">{{ ($slide['button_text'] ?? null) ?: translate('shop_now') }}</a>
                                    @endif
                                    <a href="{{ $slide['second_link'] }}" class="lk-hero-second">{{ ($slide['second_button_text'] ?? null) ?: translate('read_more') }}</a>
                                </div>
                            @elseif (!empty($slide['link']))
                                <a href="{{ $slide['link'] }}" class="ml-btn ml-btn-light">{{ ($slide['button_text'] ?? null) ?: translate('shop_now') }}</a>
                            @endif
                        </div>
                    @endif

                    {{-- The slide itself, not only its button. Counted against the banner row when
                         the slide came from one; a card typed into the builder has no such row. --}}
                    @include('theme-sections.partials._card-link', [
                        'link' => $slide['link'] ?? null,
                        'label' => $slide['title'] ?? null,
                        'bannerId' => $slide['banner_id'] ?? null,
                    ])
                </div>
            @endforeach
        </div>

        @if ((count($slides) > 1 && ($settings['autoplay'] ?? true)) || collect($slides)->contains(fn (array $slide): bool => count(array_filter($slide['images'] ?? [])) > 1))
            @include('theme-sections.partials._pause')
        @endif
        @if (count($slides) > 1)
            <button type="button" class="ml-hero__nav is-prev" data-ml-slide="prev" aria-label="{{ translate('previous') }}">&#8249;</button>
            <button type="button" class="ml-hero__nav is-next" data-ml-slide="next" aria-label="{{ translate('next') }}">&#8250;</button>
            <div class="ml-hero__dots">
                @foreach ($slides as $slide)
                    <button type="button" class="{{ $loop->first ? 'is-active' : '' }}" aria-label="{{ translate('go_to_slide') }} {{ $loop->iteration }}"></button>
                @endforeach
            </div>
        @endif
    </div>
@endif
