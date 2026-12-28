{{-- The few facts a reader looks for first, side by side under one line; $sum, a name with its figure, stands last and larger. --}}
@props(['facts', 'sum' => null])
@php($facts = array_filter($facts, static fn (mixed $fact): bool => trim((string) $fact) !== ''))
@php($width = intdiv($sum ? 74 : 100, max(1, count($facts))))
<table class="deed-strip">
    <tr>
        @foreach ($facts as $name => $fact)
            <td width="{{ $width }}%"><span class="deed-quiet">{{ $name }}</span><br><span class="deed-value">{{ $fact }}</span></td>
        @endforeach
        @if ($sum)
            <td class="is-end"><span class="deed-quiet">{{ array_key_first($sum) }}</span><br><span class="deed-sum" dir="ltr">{{ reset($sum) }}</span></td>
        @endif
    </tr>
</table>
