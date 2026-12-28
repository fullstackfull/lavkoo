{{-- The values a client has to know, read from the code that sends them, so that a new one stands here on the day it is added. --}}
<div class="k-pane k-page k-page--chapters">
    @foreach ($data['enums'] ?? [] as $enum)
        <section>
            <header class="k-values__head"><h2>{{ translate($enum['means']) }}</h2><code dir="ltr">{{ $enum['name'] }}</code></header>
            @if ($enum['values'] === null)
                <x-k.empty scene="search_none" :title="translate('these_values_could_not_be_read')" :text="translate('the_place_they_are_written_in_was_renamed_or_removed')" />
            @else
                <ul class="k-values">
                    @foreach ($enum['values'] as $value)
                        <li><button type="button" data-k-copy="{{ $value }}" data-k-copied="{{ translate('Copied') }}" title="{{ translate('copy') }}"><code dir="ltr">{{ $value }}</code></button></li>
                    @endforeach
                </ul>
            @endif
            <details class="k-unfold"><summary>{{ translate('where_in_the_code') }}</summary><code dir="ltr">{{ $enum['declared_in'] }}</code></details>
        </section>
    @endforeach
</div>
