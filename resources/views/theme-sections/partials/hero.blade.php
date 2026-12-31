{{-- The opening of a page: one picture after the other, words beside or under it, and one product of the page each picture leads to, so that a price stands on the
     first screen. The slides stand in a row a finger can push; areas/home.js turns them, and the point of the slide in sight fills for as long as it stays.
     Feeds on the normalized card shape, so it renders theme-builder slides and dashboard banners identically. --}}
@php
    $slides = array_values(array_filter($slides ?? [], fn ($slide) => !empty($slide['image']) || !empty($slide['title'])));
    $height = (int) ($settings['height'] ?? 520);
    $stays = max(2000, (int) ($settings['interval'] ?? 5000));
    $goes = count($slides) > 1 && ($settings['autoplay'] ?? true);
    $shown = [];
    // The words stand where the pictures of the shop leave room for them, on the right in both languages, unless the merchant has a picture turned round with the language.
    $turned = \App\Services\Theme\Experience\ExperienceStyles::turned(section: $settings) !== '';
    $starts = $turned && session('direction') !== 'rtl' ? 'left' : 'right';
    $changes = collect($slides)->contains(fn (array $slide): bool => count(array_filter($slide['images'] ?? [])) > 1);
@endphp

@if (count($slides))
    <div class="ml-hero {{ ($settings['ken_burns'] ?? true) ? 'is-zoom' : '' }}" data-ml-slider data-autoplay="{{ $goes ? 1 : 0 }}" data-interval="{{ $stays }}"
         style="--lk-high:{{ $height }}px;--lk-stay:{{ $stays }}ms">
        <div class="ml-hero__track" @if (count($slides) > 1) role="group" aria-roledescription="carousel" aria-label="{{ translate('offers') }}" @endif>
            @foreach ($slides as $slide)
                @php
                    $overlay = max(0, min(100, (int) ($slide['overlay'] ?? 35)));
                    $side = match ($slide['align'] ?? 'start') { 'center' => 'center', 'end' => $starts === 'right' ? 'left' : 'right', default => $starts };
                    $frames = array_slice(array_values(array_filter($slide['images'] ?? [])), 1);
                    $photo = !empty($slide['image']) || !empty($slide['image_mobile']);
                    $early = $loop->first && ($index ?? null) === 0;
                    $product = ($index ?? null) === 0 || !$photo ? app(\App\Services\Theme\ProductBehindALink::class)->first(link: $slide['link'] ?? null, but: $shown) : null;
                    $shown = $product ? [...$shown, $product->id] : $shown;
                    $before = $product ? (float) $product->unit_price : 0;
                    $now = $product ? (float) getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'value') : 0;
                @endphp
                <div class="ml-hero__slide is-{{ $side }} {{ $photo ? '' : 'is-drawn' }} {{ $loop->first ? 'is-active' : '' }}"
                     style="--lk-over:{{ $overlay }}%;--lk-said:{{ ($slide['text_color'] ?? null) ?: '#ffffff' }}">
                    @if ($photo)
                        <div class="ml-hero__media {{ $frames !== [] ? 'is-frames' : '' }}" @if ($frames !== []) data-rotate="{{ max(1500, intdiv($stays, count($frames) + 1)) }}" @endif>
                            @if ($frames === [])
                                @include('theme-sections.partials.picture', ['card' => $slide, 'section' => $settings, 'loading' => $early ? 'eager' : 'lazy', 'opensThePage' => $early])
                            @else
                                <span class="ml-frame is-on">@include('theme-sections.partials.picture', ['card' => $slide, 'section' => $settings, 'loading' => $early ? 'eager' : 'lazy', 'opensThePage' => $early])</span>
                                @foreach ($frames as $frame)
                                    <span class="ml-frame">@include('theme-sections.partials.picture', ['card' => ['image' => $frame, 'image_mobile' => null, 'image_dark' => null] + $slide, 'section' => $settings])</span>
                                @endforeach
                            @endif
                        </div>
                    @else
                        <div class="ml-hero__media lk-hero-niche" aria-hidden="true">
                            @if ($product)
                                <span class="lk-arch"><img {{ sizedPicture(getStorageImages(path: $product->thumbnail_full_url, type: 'product'), sizes: '(max-width: 767.98px) 46vw, 400px') }} alt="" width="400" height="500" @if (!$early) loading="lazy" @endif decoding="async"></span>
                            @else
                                <x-lk.scene name="gift" height="300" :early="$early" />
                            @endif
                        </div>
                    @endif

                    {{-- The slide itself, not only its button. Counted against the banner row when it came from one; a card typed into the builder has no such row. --}}
                    @include('theme-sections.partials._card-link', ['link' => $slide['link'] ?? null, 'label' => $slide['title'] ?? null, 'bannerId' => $slide['banner_id'] ?? null])

                    @if ($product || !empty($slide['title']) || !empty($slide['subtitle']) || !empty($slide['link']) || !empty($slide['second_link']))
                        <div class="ml-hero__cap is-{{ in_array($slide['align'] ?? 'start', ['center', 'end'], true) ? $slide['align'] : 'start' }}">
                            @if (!empty($slide['eyebrow']))<span class="ml-eyebrow">{{ $slide['eyebrow'] }}</span>@endif
                            @if (!empty($slide['title']))<h3>{{ $slide['title'] }}</h3>@endif
                            @if (!empty($slide['subtitle']))<p>{{ $slide['subtitle'] }}</p>@endif
                            @if (!empty($slide['link']) || !empty($slide['second_link']))
                                <div class="lk-hero-links">
                                    @if (!empty($slide['link']))<a href="{{ $slide['link'] }}" class="ml-btn">{{ ($slide['button_text'] ?? null) ?: translate('shop_now') }}</a>@endif
                                    @if (!empty($slide['second_link']))<a href="{{ $slide['second_link'] }}" class="lk-hero-second">{{ ($slide['second_button_text'] ?? null) ?: translate('read_more') }}</a>@endif
                                </div>
                            @endif
                            @if ($product)
                                <a href="{{ route('product', $product->slug) }}" class="lk-hero-product">
                                    <img {{ sizedPicture(getStorageImages(path: $product->thumbnail_full_url, type: 'product'), sizes: '64px') }} alt="" width="64" height="64" @if (!$early) loading="lazy" @endif decoding="async">
                                    <span class="lk-hero-product__name">{{ $product->name }}</span>
                                    <x-lk.price :now="getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string')" :before="$now < $before ? webCurrencyConverter(amount: $before) : null" />
                                </a>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        @if (count($slides) > 1 || $changes)
            <div class="ml-hero__bar">
                @if (count($slides) > 1)
                    <button type="button" class="ml-hero__nav is-prev" data-ml-slide="prev" aria-label="{{ translate('previous') }}"><x-lk.icon name="chevron-start" /></button>
                    <div class="ml-hero__dots">
                        @foreach ($slides as $slide)
                            <button type="button" class="{{ $loop->first ? 'is-active' : '' }}" @if ($loop->first) aria-current="true" @endif aria-label="{{ translate('go_to_slide') }} {{ $loop->iteration }}"></button>
                        @endforeach
                    </div>
                    <button type="button" class="ml-hero__nav is-next" data-ml-slide="next" aria-label="{{ translate('next') }}"><x-lk.icon name="chevron-end" /></button>
                @endif
                @if ($goes || $changes)
                    @include('theme-sections.partials._pause', ['place' => 'is-beside'])
                @endif
            </div>
        @endif
    </div>
@endif
