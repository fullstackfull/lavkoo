@props(['rows', 'heading' => null, 'currency' => null, 'total' => null])
@php
    $isRightToLeft = (session('direction') ?? 'ltr') === 'rtl';
    $start = $isRightToLeft ? 'right' : 'left';
    $end = $isRightToLeft ? 'left' : 'right';
@endphp
<table class="paper-rows" width="100%" autosize="1">
    <thead>
        <tr>
            <th width="9%" align="center">{{ translate('SL') }}</th>
            <th align="{{ $start }}">{{ $heading ?? translate('details') }}</th>
            <th width="32%" align="{{ $end }}">{{ translate('amount') }}</th>
        </tr>
    </thead>
    <tbody>
        @if ($currency)
            <tr class="paper-currency">
                <td></td>
                <td colspan="2" align="{{ $start }}">{{ translate('totals') }} &mdash; {{ $currency }}</td>
            </tr>
        @endif
        @foreach ($rows as $name => $figure)
            <tr>
                <td align="center">{{ $loop->iteration }}</td>
                <td align="{{ $start }}">{{ $name }}</td>
                <td align="{{ $end }}"><span dir="ltr">{{ $figure }}</span></td>
            </tr>
        @endforeach
        @if ($total)
            <tr class="paper-total">
                <td></td>
                <td align="{{ $start }}">{{ array_key_first($total) }}</td>
                <td align="{{ $end }}"><span dir="ltr">{{ reset($total) }}</span></td>
            </tr>
        @endif
    </tbody>
</table>
