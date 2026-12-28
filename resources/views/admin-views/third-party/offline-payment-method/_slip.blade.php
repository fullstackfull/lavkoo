{{-- The slip of a transfer, as the customer meets it: above the tear what we tell, below it what the customer writes. On the page of its form it follows every key (connections.js). --}}
@php
    $level ??= 3;
    $told = (array) $told;
    $asked = (array) $asked;
    $nameOf = static fn (?string $key): string => ucwords(translateIfKnown(str_replace('_', ' ', (string) $key)));
    $known = collect([...array_column($told, 'input_name'), ...array_column($asked, 'customer_input')])->mapWithKeys(static fn (string $key): array => [trim(str_replace('_', ' ', $key)) => $nameOf($key)]);
@endphp
<article class="k-slip" data-k-slip="{{ $known->toJson() }}">
    <div class="k-slip__told">
        <header class="k-slip__head">
            <span class="k-slip__mark" aria-hidden="true"><x-k.icon name="bank" :size="20" /></span>
            <h{{ $level }} class="k-slip__name" dir="auto" data-k-slip-name data-k-empty="{{ translate('payment_method_name') }}">{{ $name ?: translate('payment_method_name') }}</h{{ $level }}>
            @isset($row)@include('admin-views.partials._market-mark-of-a-settings-row', ['row' => $row])@endisset
        </header>
        <p class="k-slip__who">{{ translate('we_tell_the_customer') }}</p>
        <dl class="k-slip__lines" data-k-slip-told>
            @foreach ($told as $line)
                <div><dt dir="auto">{{ $nameOf($line['input_name'] ?? '') }}</dt><dd dir="auto">{{ $line['input_data'] ?? '' }}</dd></div>
            @endforeach
        </dl>
        @if ($told === [])<p class="k-slip__none">{{ translate('nothing_is_written_here_yet') }}</p>@endif
    </div>
    <div class="k-slip__asked">
        <p class="k-slip__who">{{ translate('the_customer_tells_us') }}</p>
        <ul class="k-slip__lines" data-k-slip-asked>
            @foreach ($asked as $line)
                <li @class(['is-must' => ($line['is_required'] ?? 0) == 1])><b dir="auto">{{ $nameOf($line['customer_input'] ?? '') }}</b><i dir="auto">{{ $line['customer_placeholder'] ?? '' }}</i></li>
            @endforeach
        </ul>
        @if ($asked === [])<p class="k-slip__none">{{ translate('nothing_is_written_here_yet') }}</p>@endif
    </div>
</article>
