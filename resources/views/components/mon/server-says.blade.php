@props(['note' => null, 'remedy' => null, 'source' => null, 'open' => false])
{{-- What has to be done stands first, in the language of the reader. Under it the words of the server itself and the command that repairs it, for whoever looks after the server: English, from left to right. --}}
@if ($note || $remedy || $source)
    <details {{ $attributes->merge(['class' => 'k-mr-says']) }} @if ($open) open @endif>
        <summary>{{ $remedy ? translate('how_to_put_it_right') : translate('what_the_server_says') }}</summary>
        @if ($remedy)<p class="k-mr-says__how">{{ \App\Services\Monitoring\RemedyInWords::of(remedy: $remedy) }}</p>@endif
        <div dir="ltr" lang="en">
            @if ($note)<p>{{ $note }}</p>@endif
            @if ($remedy)<p class="k-mr-says__do">{{ $remedy }}</p>@endif
            @if ($source)<small>{{ $source }}</small>@endif
        </div>
    </details>
@endif
