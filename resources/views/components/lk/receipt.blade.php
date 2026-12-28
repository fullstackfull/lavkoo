@props(['lines' => [], 'sum' => null])
{{-- What it comes to. lines: [['label', 'value', 'kind' => 'saving'|null, 'class' => what a script looks for on the amount], …]; sum: ['label', 'value', 'class']. Amounts arrive written; lines of a page's own go into the slot. --}}
<div {{ $attributes->class(['lk-receipt']) }}>
    @foreach ($lines as $line)
        <div @class(['lk-receipt__line', 'is-' . ($line['kind'] ?? '') => !empty($line['kind'])])><span>{{ $line['label'] }}</span><span class="{{ $line['class'] ?? '' }}">{{ $line['value'] }}</span></div>
    @endforeach
    {{ $slot }}
    @if ($sum)<div class="lk-receipt__sum"><span>{{ $sum['label'] }}</span><x-lk.price :now="$sum['value']" :written="$sum['class'] ?? null" /></div>@endif
</div>
