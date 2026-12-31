@props(['now', 'before' => null, 'saving' => null, 'size' => null, 'written' => null])
{{-- Amounts as the writer of money wrote them; only the currency and the fraction step back. `written` is the class a script looks for to put a new price in, which may be plain text. size: small | large. --}}
@php
    $parts = app(\App\Services\Localization\AmountInWords::class)->partsOf(trim((string) $now));
    $amount = implode('', array_map(static fn (string $part, int $place): string => $part === '' ? '' : ($place === 1 ? e($part) : '<i>' . e($part) . '</i>'), $parts, array_keys($parts)));
@endphp
<span {{ $attributes->class(['lk-price', "is-{$size}" => $size]) }}>
    <bdi class="lk-price__now {{ $written }}">{!! $amount !!}</bdi>
    @if ($before)<del class="lk-price__before">{{ $before }}</del>@endif
    @if ($saving)<span class="lk-price__saving">{{ $saving }}</span>@endif
    {{ $slot ?? '' }}
</span>
