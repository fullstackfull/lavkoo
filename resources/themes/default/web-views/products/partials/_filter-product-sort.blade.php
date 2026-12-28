{{-- In what order a list stands. --}}
<label class="lk-sort">
    <x-lk.icon name="sort" />
    <span>{{ translate('sort_by') }}</span>
    <select class="product-list-filter-input" name="sort_by" aria-label="{{ translate('sort_by') }}">
        @foreach ([
            'latest' => translate('Default'),
            'low-high' => translate('price_from_the_lowest'),
            'high-low' => translate('price_from_the_highest'),
            'rating-high-low' => translate('rating_from_the_highest'),
            'rating-low-high' => translate('rating_from_the_lowest'),
            'a-z' => translate('name_from_a_to_z'),
            'z-a' => translate('name_from_z_to_a'),
        ] as $__order => $__says)
            <option value="{{ $__order }}" @selected((request('sort_by') ?: 'latest') === $__order)>{{ $__says }}</option>
        @endforeach
    </select>
</label>
