{{-- The picture of somebody, or the first letter of the name where there is none. `wide` takes the picture of the page first. --}}
@php($__photo = ($wide ?? false) ? ($card['cover'] ?? $card['avatar']) : ($card['avatar'] ?? $card['cover']))
<span class="lk-pc__photo {{ $class }}" @if ($card['is_person']) data-pc-person @endif>
    @if ($__photo)
        <img src="{{ $__photo }}" alt="" width="{{ $width }}" height="{{ $height }}" @if (!($early ?? false)) loading="lazy" @endif decoding="async">
    @else
        <span class="lk-pc__letter" aria-hidden="true">{{ $card['initial'] }}</span>
    @endif
</span>
