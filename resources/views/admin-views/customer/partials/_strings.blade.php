{{-- The points of every country as beads on a string: what was given sits on it, what was used hangs under it. Expects $points of App\Services\Customer\PointsOnStrings and
     $isWhole, whether nothing narrows it. --}}
@php
    $time = $points['time'];
    // The one string of a shop of one country needs no name.
    $areNamed = count($points['strings']) > 1 || \App\Services\Storefront\StorefrontResolver::fromConfig()->isEnabled();
@endphp
<div class="k-strings">
    <table>
        <thead>
        <tr>
            <th scope="col">@if ($areNamed){{ translate('Country') }}@endif</th>
            <td class="k-strings__key" aria-hidden="true"><span><i class="k-bead"></i>{{ translate('points_given') }}</span><span><i class="k-bead is-used"></i>{{ translate('points_used') }}</span></td>
            <th scope="col">{{ translate('points_given') }}</th>
            <th scope="col">{{ translate('points_used') }}</th>
            <th scope="col">{{ $isWhole ? translate('left_to_them') : translate('difference') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($points['strings'] as $string)
            <tr style="--k-i: {{ $loop->index }}">
                <th scope="row">@if ($areNamed){{ $string['market'] }}@endif</th>
                <td class="k-string" aria-hidden="true">
                    <svg viewBox="0 0 100 100" preserveAspectRatio="none"><path d="M0 22 Q50 74 100 22" /></svg>
                    @foreach ($string['beads'] as $bead)
                        <span style="--k-at: {{ $bead['at'] }}; --k-hangs: {{ $bead['hangs'] }}; --k-b: {{ $loop->index }}" data-k-tip="{{ $bead['name'] }}" data-k-tip-note="{{ translate('points_given') }} {{ $bead['says']['given'] }}{{ session('direction') === 'rtl' ? '،' : ',' }} {{ translate('points_used') }} {{ $bead['says']['used'] }}">
                            @if ($bead['given'])<i class="k-bead" style="--k-size: {{ $bead['given'] }}"></i>@endif
                            @if ($bead['used'])<i class="k-bead is-used" style="--k-size: {{ $bead['used'] }}"></i>@endif
                        </span>
                    @endforeach
                </td>
                <td class="k-num" data-k-name="{{ translate('points_given') }}">{{ $string['given'] }}</td>
                <td class="k-num" data-k-name="{{ translate('points_used') }}">{{ $string['used'] }}</td>
                <td class="k-num" data-k-name="{{ $isWhole ? translate('left_to_them') : translate('difference') }}">{{ $string['left'] }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot>
        <tr>
            <th scope="row">@if (count($points['strings']) > 1){{ translate('in_all_countries') }}@endif</th>
            <td class="k-strings__time" aria-hidden="true">
                @foreach (array_filter(array_keys($time->columns), $time->isNamed(...)) as $place)
                    <span style="--k-at: {{ round(($place + .5) / count($time->columns) * 100, 2) }}">{{ $time->nameOf($place) }}@if ($time->belongsTo($place)) <small>{{ $time->belongsTo($place) }}</small>@endif</span>
                @endforeach
            </td>
            @if (count($points['strings']) > 1)
                <td class="k-num" data-k-name="{{ translate('points_given') }}">{{ $points['inAll']['given'] }}</td>
                <td class="k-num" data-k-name="{{ translate('points_used') }}">{{ $points['inAll']['used'] }}</td>
                <td class="k-num" data-k-name="{{ $isWhole ? translate('left_to_them') : translate('difference') }}">{{ $points['inAll']['left'] }}</td>
            @endif
        </tr>
        </tfoot>
    </table>
</div>
