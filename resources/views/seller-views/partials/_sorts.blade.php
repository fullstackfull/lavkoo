{{-- The head of a column that puts the list in order: up, down, and back to its own order. $key is what the address calls it. --}}
@php
    $isSorted = request('sort') === $key;
    $goesDown = $isSorted && request('dir') === 'desc';
@endphp
<th class="k-sorts {{ $class ?? '' }}" aria-sort="{{ $isSorted ? ($goesDown ? 'descending' : 'ascending') : 'none' }}">
    <a class="k-sort" href="{{ $filters->urlSort($key) }}">{{ $slot ?? $name }}<i class="k-sort__way" aria-hidden="true"><x-k.icon name="arrow-end" :size="12" /></i></a>
</th>
