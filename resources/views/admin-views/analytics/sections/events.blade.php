{{-- Everything the visits left behind, counted on an abacus: a rod for each kind of event and a bead for every so many. There is no revenue here on purpose: an order that was placed and a payment that
     succeeded are two events about the same money, and a column would invite adding one sale twice. --}}
@php
    use App\Services\Analytics\Reporting\WordsOfTheVisits;

    $rows = collect($data['events']['rows'] ?? [])->sortByDesc('events')->values();
    $most = (int) $rows->max('events');
    $beads = 30;
    $worth = 1;
    foreach ([1, 2, 5, 10, 20, 50, 100, 200, 500, 1000, 2000, 5000, 10000, 20000, 50000, 100000, 500000, 1000000] as $round) {
        $worth = $round;
        if ($most <= $round * $beads) {
            break;
        }
    }
@endphp
<section class="k-pane k-abacus" data-k-few aria-label="{{ translate('every_recorded_event') }}">
    @if ($rows->isEmpty())
        @include('admin-views.analytics.sections._empty', ['state' => $data['events']['state'] ?? 'no_traffic'])
    @else
        <header class="k-abacus__head">
            <p>{{ translate('written_down_in_all') }}<strong class="k-num">{{ number_format($rows->sum('events')) }}</strong></p>
            <p class="k-legend"><span><i class="k-abacus__bead" aria-hidden="true"></i>{{ translate('one_bead_stands_for') }}: <b class="k-num">{{ number_format($worth) }}</b></span></p>
            <a class="k-round k-round--small" href="{{ route('admin.analytics.export', ['dimension' => 'event', ...$window->asked()]) }}" aria-label="{{ translate('export_csv') }}: {{ translate('every_recorded_event') }}" data-k-tip="{{ translate('export_csv') }}"><x-k.icon name="download" :size="16" /></a>
        </header>
        <table>
            <thead><tr><th scope="col">{{ translate('event') }}</th><th scope="col"><span class="visually-hidden">{{ translate('times') }}</span></th><th scope="col" class="is-figure">{{ translate('times') }}</th><th scope="col" class="is-figure">{{ translate('visits') }}</th></tr></thead>
            <tbody>
            @foreach ($rows as $row)
                @php($strung = $row['events'] / $worth)
                <tr>
                    <th scope="row">{{ WordsOfTheVisits::of(dimension: 'event', key: (string) $row['key']) }}</th>
                    <td class="k-abacus__rod"><span aria-hidden="true">@for ($bead = 0; $bead < min($beads, max(1, (int) ceil($strung))); $bead++)<i class="k-abacus__bead" style="--k-whole: {{ round(min(1, max(.34, $strung - $bead)), 2) }}; --k-turn: {{ $bead }}"></i>@endfor</span></td>
                    <td class="is-figure"><b class="k-num">{{ number_format($row['events']) }}</b></td>
                    <td class="is-figure">{{ number_format($row['sessions']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
