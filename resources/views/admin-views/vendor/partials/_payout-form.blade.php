{{-- The paper a shop fills in to be paid: each field has the place its answer needs. Expects `name`, `lines` (method_fields), `for` (who may use it), `first`. On the page of its form it follows every key (shops.js). --}}
@php
    $level ??= 3;
    $nameOf = static fn (?string $key): string => ucfirst(translateIfKnown(trim(str_replace('_', ' ', (string) $key))));
    $known = collect($lines)->pluck('input_name')->filter()->mapWithKeys(static fn (string $key): array => [trim(str_replace('_', ' ', $key)) => $nameOf($key)]);
@endphp
<article @class(['k-blank', 'is-first' => $first ?? false]) data-k-blank="{{ $known->toJson() }}">
    <header class="k-blank__head">
        <p>{{ translate('form_of_a_payout') }}</p>
        <h{{ $level }} class="k-blank__name" dir="auto" data-k-blank-name data-k-empty="{{ translate('method_name') }}">{{ $name ?: translate('method_name') }}</h{{ $level }}>
        @isset($row)@include('admin-views.partials._market-mark-of-a-settings-row', ['row' => $row])@endisset
        <span class="k-blank__first" data-k-blank-first @if (!($first ?? false)) hidden @endif><x-k.icon name="star" :size="14" />{{ translate('stands_first') }}</span>
    </header>
    <ol class="k-blank__lines" data-k-blank-lines>
        @foreach ($lines as $line)
            <li class="{{ ($line['is_required'] ?? 0) ? 'is-must' : '' }}" data-k-kind="{{ $line['input_type'] ?? 'string' }}"><b dir="auto">{{ $nameOf($line['input_name'] ?? '') }}</b><i dir="auto">{{ $line['placeholder'] ?? '' }}</i></li>
        @endforeach
    </ol>
    <p class="k-blank__for">{{ translate('method_for') }}: <span data-k-blank-for data-k-empty="{{ translate('offered_to_nobody') }}">{{ $for ?: translate('offered_to_nobody') }}</span></p>
</article>
