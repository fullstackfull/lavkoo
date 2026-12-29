@props([
    'items',   // [['count' =>, 'text' =>, 'href' =>, 'tone' => warning|danger, 'leads' => false, 'note' => null, 'scene' => null], …], the most pressing first
])
@php
    $waiting = array_filter($items, fn (array $item): bool => (int) $item['count'] > 0);
    $first = collect($waiting)->firstWhere('leads', true) ?? collect($waiting)->first();
@endphp
{{-- What waits for a hand. The first of it is the one lamp of the page; the rest stands in the shade beside it. --}}
<section {{ $attributes->merge(['class' => 'k-attention']) }}>
    <h2 class="k-attention__title visually-hidden">{{ translate('needs_your_attention') }}</h2>
    @if ($waiting)
        <a href="{{ $first['href'] }}" class="k-lamp" data-k-cut="top-end" data-k-cut-radius="26" data-k-cut-button="21">
            <span class="k-lamp__count k-num" data-k-count="{{ (int) $first['count'] }}">{{ number_format((int) $first['count']) }}</span>
            <span class="k-lamp__words">{{ $first['text'] }}</span>
            @isset($first['note'])<span class="k-lamp__more">{{ $first['note'] }}</span>@endisset
            @isset($first['scene'])<x-k.scene :name="$first['scene']" :height="118" class="k-lamp__scene" />@endisset
            <span class="k-lamp__go"><x-k.icon name="arrow-out" :size="19" :directional="true" /></span>
        </a>
        <ul class="k-attention__rest">
            @foreach ($waiting as $item)
                @continue($item === $first)
                <li>
                    <a href="{{ $item['href'] }}" class="k-attention__item k-attention__item--{{ $item['tone'] ?? 'warning' }}">
                        <span class="k-attention__count k-num">{{ number_format((int) $item['count']) }}</span>
                        <span class="k-attention__text">{{ $item['text'] }}</span>
                    </a>
                </li>
            @endforeach
            {{ $slot }}
        </ul>
    @else
        <div class="k-pane k-attention__none">
            <x-k.scene name="rings_link" />
            <p>{{ translate('nothing_is_waiting_for_you_in_this_period') }}</p>
        </div>
        <ul class="k-attention__rest">{{ $slot }}</ul>
    @endif
</section>
