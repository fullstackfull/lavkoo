@props(['name', 'script' => false, 'here' => false])
{{-- What only the pages of one family wear and do: resources/assets/lavkoo/areas/<name>.scss, and with `script` also <name>.js. It stands first in the content and is written into the head after the look,
     so the page is never seen without it. `here` writes it on the spot, for an answer that is put into a page already open. --}}
@php
    $sheet = "assets/lavkoo/css/areas/{$name}.css";
    $link = '<link rel="stylesheet" href="' . e(dynamicAsset(path: 'public/' . $sheet)) . '?v=' . (@filemtime(public_path($sheet)) ?: 1) . '">';
@endphp
@if ($here)
    {!! $link !!}
@else
    @pushOnce('look', 'lk-area-' . $name)
        {!! $link !!}
    @endPushOnce
@endif
@if ($script)
    @pushOnce('script', 'lk-area-script-' . $name)
        <script src="{{ dynamicAsset(path: 'public/assets/lavkoo/js/areas/' . $name . '.js') }}?v={{ @filemtime(public_path("assets/lavkoo/js/areas/{$name}.js")) ?: 1 }}"></script>
    @endPushOnce
@endif
