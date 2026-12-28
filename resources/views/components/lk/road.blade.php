@props(['stations' => [], 'lying' => false])
{{-- The way of an order. stations: [['name', 'icon', 'state' => 'done'|'now'|'ahead'|'lost', 'when' => written or null], …]. It stands upright on a phone unless `lying`. What is travelled is a line, what is ahead are dots. --}}
<ol {{ $attributes->class(['lk-road', 'is-lying' => $lying]) }}>
    @foreach ($stations as $station)
        <li class="is-{{ $station['state'] }}" @if ($station['state'] === 'now') aria-current="step" @endif>
            <span class="lk-road__mark" aria-hidden="true"><x-lk.icon :name="$station['state'] === 'done' ? 'check' : ($station['icon'] ?? 'pin')" /></span>
            <span class="lk-road__name">{{ $station['name'] }}</span>
            @if (!empty($station['when']))<span class="lk-road__when">{{ $station['when'] }}</span>@endif
        </li>
    @endforeach
</ol>
