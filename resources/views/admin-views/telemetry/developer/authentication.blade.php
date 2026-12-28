@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- The board the keys hang on: each is as long as what it opens. Read from what really stands before the addresses, not from a setting. --}}
@php
    $schemes = collect($data['schemes'])->unique('mechanism')
        ->filter(static fn (array $scheme): bool => ($data['usage'][$scheme['mechanism']] ?? 0) > 0)
        ->sortByDesc(static fn (array $scheme): int => $data['usage'][$scheme['mechanism']]);
    $most = max(1, ...$schemes->map(static fn (array $scheme): int => $data['usage'][$scheme['mechanism']])->values()->all());
@endphp
<section class="k-pane k-keys">
    <ul>
        @foreach ($schemes as $scheme)
            @php($count = $data['usage'][$scheme['mechanism']])
            @php($key = Words::ofAuth(mechanism: $scheme['mechanism'], note: $scheme['note']))
            <li>
                <div class="k-keys__key" style="--k-long: {{ round(sqrt($count / $most), 3) }}">
                    <span class="k-keys__bow"><b class="k-num">{{ number_format($count) }}</b></span><i aria-hidden="true"></i>
                    <small>{{ translate('endpoints_it_opens') }}</small>
                </div>
                <div class="k-keys__says">
                    <h2>{{ $key['name'] }}</h2>
                    <p>{{ $key['says'] }}</p>
                    <p>{{ translate('who_shows_this_key') }}: <b>{{ Words::ofCaller(audience: $scheme['actor']) }}</b></p>
                    @if (str_starts_with($scheme['header'], 'Authorization'))@include('admin-views.telemetry.developer._code', ['code' => $scheme['header'], 'language' => 'http'])@endif
                </div>
            </li>
        @endforeach
        @if (($data['usage']['public'] ?? 0) > 0)
            <li class="is-open">
                <div class="k-keys__key">
                    <span class="k-keys__bow"><b class="k-num">{{ number_format($data['usage']['public']) }}</b></span>
                    <small>{{ translate('endpoints') }}</small>
                </div>
                <div class="k-keys__says">
                    <h2>{{ translate('open_to_everybody') }}</h2>
                    <p>{{ translate('they_ask_for_no_key_some_answer_differently_when_a_customer_shows_one_and_say_so_on_their_own_page') }}</p>
                </div>
            </li>
        @endif
    </ul>
</section>
