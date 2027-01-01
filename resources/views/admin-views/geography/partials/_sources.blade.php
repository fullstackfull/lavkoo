{{-- The licence asks for this to be seen. Expects $sources. --}}
@if ($sources->isNotEmpty())
    <footer class="k-world__sources">
        @foreach ($sources as $source)
            <p dir="ltr">{{ $source->attribution }} @if ($source->url)<a href="{{ $source->url }}" rel="noopener" target="_blank">{{ $source->name }}</a>@endif @if ($source->licence_url)<a href="{{ $source->licence_url }}" rel="noopener license" target="_blank">{{ $source->licence }}</a>@endif</p>
        @endforeach
    </footer>
@endif
