@props([
    'off' => null,    // what it takes off, already written: "15%", "50.00 SAR"
    'name' => null,
    'for' => null,    // on what, or for whom
    'code' => null,
    'rows' => [],     // [[label, value], …] on the part that is torn off
])
{{-- A coupon drawn as a ticket. The slots `head` and the default one take the place of the figures where a form writes them (data-k-mirror). --}}
<div {{ $attributes->merge(['class' => 'k-ticket']) }}>
    <div class="k-ticket__head">
        @isset($head){{ $head }}@else
            <strong class="k-ticket__off">{{ $off }}</strong>
            @if ($name)<span class="k-ticket__name" dir="auto">{{ $name }}</span>@endif
            @if ($for)<span class="k-ticket__for">{{ $for }}</span>@endif
        @endisset
    </div>
    <div class="k-ticket__foot">
        @if ($code)<span class="k-ticket__code" aria-label="{{ $code }}">@foreach (mb_str_split($code) as $letter)<i aria-hidden="true">{{ $letter }}</i>@endforeach</span>@endif
        @if ($rows)
            <dl class="k-ticket__rows">@foreach ($rows as [$label, $value])<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
        @endif
        {{ $slot }}
    </div>
</div>
