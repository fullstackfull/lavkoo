{{-- The logo the provider gave, or its name as text. Nothing is drawn in its place. --}}
<span class="k-pay-mark">@if ($logo)<img src="{{ $logo['light'] }}" alt="{{ $name }}" loading="lazy">@else<bdi class="k-plan-name">{{ $name }}</bdi>@endif</span>
