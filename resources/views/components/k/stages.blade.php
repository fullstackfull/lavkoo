@props(['status', 'moments' => []])      {{-- moments: when the order came to each status, by the status --}}
{{-- How far one order has come. An order that left the way says so at its end, after the places it had reached. --}}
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
        @foreach (array_intersect_key($stages, $moments) as $key => $label)
            <li class="k-stages__stage is-done">
                <x-k.icon name="check" :size="15" />
                <span>{{ $label }}</span>
                <time>{{ dateForItsReaders($moments[$key], 'j M g:i A') }}</time>
            </li>
        @endforeach
        <li class="k-stages__stage is-left" aria-current="step">
            <x-k.icon name="close" :size="16" />
            <span>{{ $status === 'failed' ? translate('failed_to_Deliver') : translate($status) }}</span>
            @isset($moments[$status])<time>{{ dateForItsReaders($moments[$status], 'j M g:i A') }}</time>@endisset
        </li>
    @else
        @foreach ($stages as $key => $label)
            <li class="k-stages__stage{{ $loop->index < $reached ? ' is-done' : ($loop->index === $reached ? ' is-now' : '') }}" @if ($loop->index === $reached) aria-current="step" @endif>
                @if ($loop->index < $reached || $status === 'delivered')<x-k.icon name="check" :size="15" />@endif
                <span>{{ $label }}</span>
                @isset($moments[$key])<time>{{ dateForItsReaders($moments[$key], 'j M g:i A') }}</time>@endisset
            </li>
        @endforeach
    @endif
</ol>
