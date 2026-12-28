@props([
    'order',    // the App\Services\Panel\OrderOfAList of the page
    'names',    // what each column is called: ['amount' => 'المبلغ']
])
{{-- The order of a list in one field: for a list that is drawn and has no heads, and on a phone, where a table folds and loses them. --}}
<label {{ $attributes->class(['k-sort-by', 'is-asked' => $order->isAsked()]) }}>
    <x-k.icon name="sort" :size="16" />
    <span class="visually-hidden">{{ translate('sort_by') }}</span>
    <select data-k-goes autocomplete="off">
        @foreach ($order->ways(names: $names) as $way)<option value="{{ $way['address'] }}" @selected($way['stands'])>{{ $way['says'] }}</option>@endforeach
    </select>
</label>
