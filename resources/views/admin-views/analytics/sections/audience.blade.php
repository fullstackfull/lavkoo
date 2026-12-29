@php
    use App\Services\Analytics\Reporting\OutOfAHundred;
    use App\Services\Analytics\Reporting\WordsOfTheVisits;

    $asked = [
        'device' => ['devices', translate('device')],
        'new_vs_returning' => ['new_vs_returning', translate('visitor')],
        'country' => ['countries', translate('country')],
        'language' => ['languages', translate('the_language')],
        'os' => ['os', translate('system')],
        'browser' => ['browsers', translate('browser')],
        'app_version' => ['app_versions', translate('mobile_app_versions')],
    ];
    $most = 6;
    $crowds = collect($asked)->map(static function (array $one, string $dimension) use ($data, $most): array {
        $rows = collect($data[$one[0]]['rows'] ?? [])->where('sessions', '>', 0)->values();
        $told = $rows->take($rows->count() > $most ? $most - 1 : $most)->map(static fn (array $row): array => ['name' => WordsOfTheVisits::of(dimension: $dimension, key: (string) $row['key']), 'market' => $dimension === 'country' && strlen((string) $row['key']) === 2 ? (string) $row['key'] : null, 'visits' => $row['sessions']]);
        $rest = (int) $rows->skip($told->count())->sum('sessions');
        $told = $rest > 0 ? $told->push(['name' => translate('others'), 'market' => null, 'visits' => $rest]) : $told;
        $people = OutOfAHundred::of($told->pluck('visits')->all());

        return ['parts' => $told->map(static fn (array $part, int $index): array => $part + ['people' => $people[$index]])->all()];
    });
    $isRecorded = static fn (string $dimension): bool => $dimension !== 'country' || collect($data['countries']['rows'] ?? [])->contains(static fn (array $row): bool => $row['key'] !== '(not set)');
    $standing = collect($crowds['device']['parts'])->flatMap(static fn (array $part, int $index): array => array_fill(0, $part['people'], $index + 1))->all();
@endphp
<section class="k-pane k-crowd" data-k-crowd aria-label="{{ translate('audience') }}">
    <header class="k-crowd__head">
        <h2 class="k-title">{{ translate('out_of_a_hundred_visits') }}</h2>
        <div class="k-segments" data-k-segments role="group" aria-label="{{ translate('told_by') }}">
            @foreach ($asked as $dimension => [$part, $called])
                <button type="button" data-k-by="{{ $dimension }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $called }}</button>
            @endforeach
        </div>
    </header>
    @if ($standing)
        <div class="k-crowd__field">
            <div class="k-crowd__people" aria-hidden="true" data-k-people>
                @foreach ($standing as $slice)<i data-k-slice="{{ $slice }}" style="--k-turn: {{ $loop->index }}"></i>@endforeach
            </div>
            @foreach ($asked as $dimension => [$part, $called])
                <div class="k-crowd__told" data-k-told="{{ $dimension }}" data-k-shares="{{ json_encode(array_column($crowds[$dimension]['parts'], 'people')) }}" @if (!$loop->first) hidden @endif>
                    @if (!$isRecorded($dimension))
                        <p class="k-crowd__unknown"><strong>{{ translate('country_is_not_being_recorded') }}</strong>{{ translate('country_comes_from_a_header_a_cdn_resolves_set_analytics_country_header_to_cf_ipcountry_behind_cloudflare_no_geo_lookup_is_performed_on_the_request_path_and_no_precise_location_is_ever_stored') }}</p>
                    @elseif ($crowds[$dimension]['parts'] === [])
                        <p class="k-crowd__unknown">{{ translate('no_traffic_in_this_period') }}</p>
                    @else
                        <ol>
                            @foreach ($crowds[$dimension]['parts'] as $one)
                                <li data-k-slice="{{ $loop->iteration }}"><b class="k-num">{{ $one['people'] }}</b><span>@if ($one['market'])<x-k.flag :market="$one['market']" :size="18" />@endif{{ $one['name'] }}</span></li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        @include('admin-views.analytics.sections._empty', ['state' => $data['devices']['state'] ?? 'no_traffic'])
    @endif
</section>

@foreach ($asked as $dimension => [$part, $called])
    @continue(!$isRecorded($dimension))
    <div data-k-told="{{ $dimension }}" @if (!$loop->first) hidden @endif>
        @include('admin-views.analytics.sections._breakdown', ['breakdown' => $data[$part], 'title' => $called, 'label' => $called, 'dimension' => $dimension])
    </div>
@endforeach
