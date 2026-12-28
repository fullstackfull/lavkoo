@props([
    'order',    // the App\Services\Panel\OrderOfAList of the page
    'by',       // the column, by its name in the address
])
{{-- The head of a column that puts the list in order. A column the list does not offer (amounts of several currencies) is a head like the others. --}}
<th {{ $attributes->class(['k-sorts' => $order->offers($by)]) }} @if ($order->offers($by)) aria-sort="{{ $order->ariaOf($by) }}" @endif>
    @if ($order->offers($by))
        <a class="k-sort" href="{{ $order->pressed($by) }}" title="{{ $order->wordsOfTheNext($by) }}">{{ $slot }}<i class="k-sort__way" aria-hidden="true"><x-k.icon name="arrow-end" :size="12" /></i></a>
    @else
        {{ $slot }}
    @endif
</th>
