@props(['status'])
{{-- How far one order has come. An order that left the way says so at its end. --}}
@php
    $stages = [
        'pending' => translate('pending'),
        'confirmed' => translate('confirmed'),
        'processing' => translate('packaging'),
        'out_for_delivery' => translate('out_for_delivery'),
        'delivered' => translate('delivered'),
    ];
    $reached = array_search($status, array_keys($stages), true);
@endphp
<ol {{ $attributes->merge(['class' => 'k-stages' . ($reached === false ? ' has-left' : '')]) }}>
    @if ($reached === false)
        <li class="k-stages__stage is-left" aria-current="step">
            <x-k.icon name="close" :size="16" />
            <span>{{ $status === 'failed' ? translate('failed_to_Deliver') : translate($status) }}</span>
        </li>
    @else
        @foreach ($stages as $label)
            <li class="k-stages__stage{{ $loop->index < $reached ? ' is-done' : ($loop->index === $reached ? ' is-now' : '') }}" @if ($loop->index === $reached) aria-current="step" @endif>
                @if ($loop->index < $reached || $status === 'delivered')<x-k.icon name="check" :size="15" />@endif
                <span>{{ $label }}</span>
            </li>
        @endforeach
    @endif
</ol>
