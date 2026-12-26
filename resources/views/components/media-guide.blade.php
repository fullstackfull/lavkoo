{{-- What fits a field that takes a picture, a film or a file: a line that is always in view, the rest behind it, and a word on the file that was chosen. --}}
@props(['for' => null, 'specification' => null, 'when' => null])
@php
    $guide = $specification ?? pictureGuide($for);
@endphp
@once
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/css/media-guide.css') }}">
    <script type="application/json" data-media-guide-words>@json(\App\Services\Media\MediaGuideWords::forTheScript())</script>
    <script src="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/js/media-guide.js') }}" defer></script>
@endonce
<x-media-guide-words :guide="$guide" :when="$when" {{ $attributes }} />
