@props([
    'items',   // [['count' =>, 'text' =>, 'href' =>, 'tone' => warning|danger], …], the most pressing first
])
@php
    $waiting = array_filter($items, fn (array $item): bool => (int) $item['count'] > 0);
@endphp
<section {{ $attributes->merge(['class' => 'k-attention']) }}>
    <h2 class="k-attention__title">{{ translate('needs_your_attention') }}</h2>
    @if ($waiting)
        <ul>
            @foreach ($waiting as $item)
                <li>
                    <a href="{{ $item['href'] }}" class="k-attention__item k-attention__item--{{ $item['tone'] ?? 'warning' }}">
                        <span class="k-attention__count k-num">{{ $item['count'] }}</span>
                        <span class="k-attention__text">{{ $item['text'] }}</span>
                        <x-k.icon name="chevron-end" :size="15" :directional="true" />
                    </a>
                </li>
            @endforeach
        </ul>
    @else
        <p class="k-attention__none">
            <x-k.icon name="check" :size="18" />
            {{ translate('nothing_is_waiting_for_you_in_this_period') }}
        </p>
    @endif
</section>
