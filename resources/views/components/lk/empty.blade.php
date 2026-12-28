@props(['scene' => 'shelf', 'title', 'text' => null, 'level' => 2, 'height' => 148])
{{-- Nothing here yet: a picture, a sentence and always the way on (slot). --}}
<div {{ $attributes->class(['lk-empty']) }}>
    <x-lk.scene :name="$scene" :height="$height" class="lk-empty__scene" />
    <h{{ $level }} class="lk-empty__title">{{ $title }}</h{{ $level }}>
    @if ($text)<p class="lk-empty__text">{{ $text }}</p>@endif
    @if (trim($slot) !== '')<div class="lk-empty__do">{{ $slot }}</div>@endif
</div>
