{{-- The first few of a dimension on the overview, each line as long as its share; all of it stands on a page of its own ($to), where it has one. $isWhole: the parts make a whole, so they are drawn as one. --}}
@php
    use App\Services\Analytics\Reporting\WordsOfTheVisits;

    $counts ??= 'sessions';
    $rows = collect($breakdown['rows'] ?? [])->sortByDesc($counts)->take(6)->values()->all();
    $all = max(1, array_sum(array_column($rows, $counts)));
    $most = max(1, ...array_column($rows, $counts) ?: [1]);
@endphp
<section @class(['k-pane k-few', 'k-few--whole' => $isWhole ?? false])>
    <header class="k-pane__head">
        <h2 class="k-title">{{ $title }}</h2>
        <span class="k-few__do">
            @if ($rows)<a class="k-round k-round--small" href="{{ route('admin.analytics.export', ['dimension' => $dimension, ...$window->asked()]) }}" aria-label="{{ translate('export_csv') }}: {{ $title }}" data-k-tip="{{ translate('export_csv') }}"><x-k.icon name="download" :size="16" /></a>@endif
            @isset($to)<a class="k-round k-round--small" href="{{ route('admin.analytics.section', ['section' => $to, ...$window->asked()]) }}" aria-label="{{ translate('View_All') }}: {{ $title }}"><x-k.icon name="arrow-out" :size="16" :directional="true" /></a>@endisset
        </span>
    </header>
    @if (!$rows)
        <p class="k-note">{{ translate('no_traffic_in_this_period') }}</p>
    @else
        @if ($isWhole ?? false)
            <div class="k-few__one" aria-hidden="true">@foreach ($rows as $row)<i data-k-slice="{{ $loop->iteration }}" style="--k-share: {{ round(100 * $row[$counts] / $all, 2) }}"></i>@endforeach</div>
        @endif
        <ol>
            @foreach ($rows as $row)
                <li data-k-slice="{{ $loop->iteration }}" style="--k-share: {{ round(100 * $row[$counts] / $most, 2) }}%"><span><bdi>{{ WordsOfTheVisits::of(dimension: $dimension, key: (string) $row['key']) }}</bdi></span><b class="k-num">{{ ($isWhole ?? false) ? round(100 * $row[$counts] / $all, 1) . '%' : number_format($row[$counts]) }}</b></li>
            @endforeach
        </ol>
        @isset($note)<p class="k-note">{{ $note }}</p>@endisset
    @endif
</section>
