{{-- Which of the shop's products: all, or the ones people bought, praised and loved most. It stands only over a list whose page has not already said so. --}}
<div class="lk-list-which" data-lk-pill role="radiogroup" aria-label="{{ translate('filter') }}">
    @foreach (['default' => translate('all'), 'best-selling' => translate('Best_Selling'), 'top-rated' => translate('Top_Rated'), 'most-favorite' => translate('Most_Favorite')] as $__which => $__says)
        <label class="lk-list-which__one @if (($data['data_from'] ?: 'default') === $__which) is-active @endif"><input type="radio" class="product-list-filter-input" name="data_from" value="{{ $__which }}" @checked(($data['data_from'] ?: 'default') === $__which)>{{ $__says }}</label>
    @endforeach
</div>
