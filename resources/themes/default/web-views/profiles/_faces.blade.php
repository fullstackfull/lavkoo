@if ($card['faces'])
    <span class="lk-pc__faces" aria-hidden="true">@foreach ($card['faces'] as $__face)<img src="{{ $__face }}" alt="" width="160" height="160" loading="lazy" decoding="async">@endforeach</span>
@endif
