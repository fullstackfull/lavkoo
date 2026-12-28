@props(['note' => null, 'remedy' => null, 'source' => null, 'open' => false])
{{-- The words of the server itself and the command that repairs it, for whoever looks after the server: English, from left to right, in a fold. --}}
@if ($note || $remedy || $source)
    <details {{ $attributes->merge(['class' => 'k-mr-says']) }} @if ($open) open @endif>
        <summary>{{ $remedy ? translate('how_to_put_it_right') : translate('what_the_server_says') }}</summary>
        <div dir="ltr" lang="en">
            @if ($note)<p>{{ $note }}</p>@endif
            @if ($remedy)<p class="k-mr-says__do">{{ $remedy }}</p>@endif
            @if ($source)<small>{{ $source }}</small>@endif
        </div>
    </details>
@endif
