@props(['icon' => 'search', 'title', 'text' => null, 'scene' => null])
{{-- Every empty state names the situation and offers the one action that resolves it. An empty screen with no way forward is a dead end. --}}
<div {{ $attributes->merge(['class' => 'k-empty' . ($scene ? ' k-empty--pictured' : '')]) }}>
    @if ($scene)<x-k.scene :name="$scene" :height="132" />@else<span class="k-empty__art"><x-k.icon :name="$icon" :size="24" /></span>@endif
    <p class="k-empty__title">{{ $title }}</p>
    @if ($text)<p class="k-empty__text">{{ $text }}</p>@endif
    @isset($action)<div class="k-row">{{ $action }}</div>@endisset
</div>
