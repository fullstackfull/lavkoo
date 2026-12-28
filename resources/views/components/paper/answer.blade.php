@props(['figures', 'says' => null])
@php
    $start = (session('direction') ?? 'ltr') === 'rtl' ? 'right' : 'left';
    $across = min(3, max(1, count($figures)));
@endphp
<table class="paper-answer" width="100%">
    @if ($says)
        <tr>
            <td class="paper-answer-says" colspan="{{ $across }}" align="{{ $start }}">{{ $says }}</td>
        </tr>
    @endif
    @foreach (array_chunk($figures, $across, true) as $line)
        <tr>
            @foreach ($line as $name => $figure)
                <td width="{{ intdiv(100, $across) }}%" align="{{ $start }}">
                    <span class="paper-answer-name">{{ $name }}</span><br>
                    <span class="{{ $across > 1 ? 'paper-answer-figure' : 'paper-answer-alone' }}" dir="ltr">{{ $figure }}</span>
                </td>
            @endforeach
            @if (count($line) < $across)
                <td colspan="{{ $across - count($line) }}"></td>
            @endif
        </tr>
    @endforeach
</table>
