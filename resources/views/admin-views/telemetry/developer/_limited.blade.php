{{-- The addresses under one limit, with what is done with each. --}}
<ul>
    @foreach ($endpoints as $endpoint)
        @php([$methods, $path] = array_pad(explode(' ', $endpoint, 2), 2, ''))
        <li>
            @include('admin-views.telemetry.developer._verb', ['method' => substr_count($methods, '|') > 2 ? 'ANY' : $methods])
            @include('admin-views.telemetry.developer._address', ['path' => $path])
        </li>
    @endforeach
</ul>
