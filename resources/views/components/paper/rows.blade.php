{{-- The figures of a paper, line by line: name => figure, or [name, figure] where two may share a name. $measures draws how large each is beside the largest. --}}
@props(['rows', 'heading' => null, 'currency' => null, 'total' => null, 'measures' => []])
@php
    $isRightToLeft = (session('direction') ?? 'ltr') === 'rtl';
    $start = $isRightToLeft ? 'right' : 'left';
    $end = $isRightToLeft ? 'left' : 'right';
    $longest = max([0.01, ...array_map(static fn (mixed $measure): float => abs((float) $measure), $measures)]);
    $across = $measures === [] ? 1 : 2;
@endphp
<table class="paper-rows" width="100%" autosize="1">
    <thead>
        <tr>
            <th width="9%" align="center">{{ translate('SL') }}</th>
            <th align="{{ $start }}" colspan="{{ $across }}">{{ $heading ?? translate('details') }}</th>
            <th width="{{ $across === 1 ? 32 : 24 }}%" align="{{ $end }}">{{ translate('amount') }}</th>
        </tr>
    </thead>
    <tbody>
        @if ($currency)
            <tr class="paper-currency">
                <td></td>
                <td colspan="{{ $across + 1 }}" align="{{ $start }}">{{ translate('totals') }} &mdash; {{ $currency }}</td>
            </tr>
        @endif
        @foreach ($rows as $row => $said)
            @php([$name, $figure] = is_array($said) ? $said : [$row, $said])
            <tr>
                <td align="center">{{ $loop->iteration }}</td>
                <td align="{{ $start }}">{{ $name }}</td>
                @if ($across === 2)
                    <td width="28%"><x-paper.bar :share="abs((float) ($measures[$name] ?? 0)) / $longest"/></td>
                @endif
                <td align="{{ $end }}"><span dir="ltr">{{ $figure }}</span></td>
            </tr>
        @endforeach
        @if ($total)
            <tr class="paper-total">
                <td></td>
                <td align="{{ $start }}" colspan="{{ $across }}">{{ array_key_first($total) }}</td>
                <td align="{{ $end }}"><span dir="ltr">{{ reset($total) }}</span></td>
            </tr>
        @endif
    </tbody>
</table>
