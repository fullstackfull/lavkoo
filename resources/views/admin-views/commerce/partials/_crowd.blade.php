{{-- Every group beside the others: the ring is all customers, the light in it is the group, both drawn by their area. --}}
<section class="k-pane k-night k-stage k-crowd">
    <p class="k-crowd__all"><span>{{ translate('all_the_customers_of_the_shop') }}</span><b class="k-num">{{ number_format($sizes['all']) }}</b><small>{{ translate('a_customer_can_be_in_more_than_one_group') }}</small></p>
    <ul>
        @foreach ($segments->sortByDesc(static fn ($one) => $sizes['of'][$one->id] ?? 0) as $one)
            <li><a href="#segment-{{ $one->id }}" class="{{ $one->status ? '' : 'is-off' }}">
                <span class="k-crowd__ring {{ $sizes['of'][$one->id] ? '' : 'is-empty' }}" style="--k-at:{{ $sizes['all'] ? round(sqrt($sizes['of'][$one->id] / $sizes['all']) * 100, 1) : 0 }}" aria-hidden="true"><i></i></span>
                <b class="k-num">{{ number_format($sizes['of'][$one->id]) }}</b>
                <span dir="auto">{{ $one->name }}</span>
            </a></li>
        @endforeach
    </ul>
</section>
