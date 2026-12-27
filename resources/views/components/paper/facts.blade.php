@props(['facts'])
@php($start = (session('direction') ?? 'ltr') === 'rtl' ? 'right' : 'left')
<table class="paper-facts" width="100%">
    @foreach (array_chunk($facts, 2, true) as $pair)
        <tr>
            @foreach ($pair as $name => $value)
                <th width="20%" align="{{ $start }}">{{ $name }}</th>
                <td width="30%" align="{{ $start }}">{{ trim((string) $value) !== '' ? $value : '—' }}</td>
            @endforeach
            @if (count($pair) === 1)
                <td colspan="2"></td>
            @endif
        </tr>
    @endforeach
</table>
