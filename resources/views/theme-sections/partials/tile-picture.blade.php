@use('App\Services\Theme\Experience\ExperienceStyles')
@use('App\Services\Theme\Studio\PictureSizes')
@use('App\Services\Theme\Studio\PictureTones')
{{-- The picture of a tile, or the pictures that take turns in it (`frames`). --}}
@if (count($frames) < 2)
    @include('theme-sections.partials.picture', ['card' => $card, 'section' => $settings, 'placeholder' => $placeholder, 'class' => 'ml-tile__frame is-on'])
@else
    @php $__style = ExperienceStyles::picture(card: $card, section: $settings); @endphp
    <span class="lk-picture ml-tile__frames">
        @foreach ($frames as $frame)
            @php $__size = PictureSizes::of($frame); $__held = $__style ?: app(PictureTones::class)->focus(address: $frame); @endphp
            <img src="{{ $frame }}" alt="{{ $loop->first ? (($card['image_alt'] ?? null) ?: ($card['title'] ?? '')) : '' }}" width="{{ $__size['width'] ?? 1200 }}" height="{{ $__size['height'] ?? 800 }}" @if (!empty($__size['srcset'])) srcset="{{ $__size['srcset'] }}" sizes="auto, 100vw" @endif loading="lazy" decoding="async" class="ml-tile__frame {{ $loop->first ? 'is-on' : '' }}" @if ($__held) style="{{ $__held }}" @endif>
        @endforeach
    </span>
@endif
