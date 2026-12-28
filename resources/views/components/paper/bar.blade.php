@props(['share'])
@php
    $filled = round(min(1, max(0, $share)) * 200, 1);
    $from = (session('direction') ?? 'ltr') === 'rtl' ? 200 - $filled : 0;
@endphp
<svg width="150" height="5" viewBox="0 0 200 6" xmlns="http://www.w3.org/2000/svg"><rect x="0" y="0" width="200" height="6" fill="#F1EEE0"/>@if ($filled > 0)<rect x="{{ $from }}" y="0" width="{{ $filled }}" height="6" fill="#C9A77E"/>@endif</svg>
