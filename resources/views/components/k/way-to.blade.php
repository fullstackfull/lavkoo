@props(['href', 'open' => false])
<a {{ $attributes }} href="{{ $href }}" @if ($open) aria-current="page" @endif>{{ $slot }}</a>
