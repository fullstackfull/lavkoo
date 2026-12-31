@props(['path', 'media' => 'all'])
{{-- A sheet that keeps its place among the others and does not hold the page: it counts once it is there. --}}
<link rel="stylesheet" href="{{ dynamicAsset(path: $path) }}" media="print" onload="this.media='{{ $media }}'">
<noscript><link rel="stylesheet" media="{{ $media }}" href="{{ dynamicAsset(path: $path) }}"></noscript>
