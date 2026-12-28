@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- One card for each key the addresses really ask for, read from what stands before them and not from a setting. --}}
<ul class="k-keys">
    @foreach (collect($data['schemes'])->sortByDesc(fn (array $scheme): int => $data['usage'][$scheme['mechanism']] ?? 0)->unique('mechanism') as $scheme)
        @php($count = $data['usage'][$scheme['mechanism']] ?? 0)
        @if ($count > 0)
            @php($key = Words::ofAuth(mechanism: $scheme['mechanism'], note: $scheme['note']))
            <li class="k-pane">
                <header><x-k.icon name="key" :size="20" /><h2>{{ $key['name'] }}</h2><span>{{ translate('it_opens') }} <b class="k-num">{{ $count }}</b></span></header>
                <p>{{ $key['says'] }}</p>
                @if (str_starts_with($scheme['header'], 'Authorization'))@include('admin-views.telemetry.developer._code', ['code' => $scheme['header'], 'language' => 'http'])@endif
                <footer>{{ translate('who_carries_it') }}: <b>{{ Words::ofCaller(audience: $scheme['actor']) }}</b></footer>
            </li>
        @endif
    @endforeach
    @if (($data['usage']['public'] ?? 0) > 0)
        <li class="k-pane is-open">
            <header><x-k.icon name="globe" :size="20" /><h2>{{ translate('open_to_everybody') }}</h2><span>{{ translate('endpoints') }} <b class="k-num">{{ $data['usage']['public'] }}</b></span></header>
            <p>{{ translate('they_ask_for_no_key_some_answer_differently_when_a_customer_shows_one_and_say_so_on_their_own_page') }}</p>
        </li>
    @endif
</ul>
