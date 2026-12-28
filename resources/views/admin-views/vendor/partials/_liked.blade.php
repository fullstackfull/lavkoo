{{-- How the customers like what the shop sells, star by star. Expects `seller`. --}}
@php $most = max(1, ...array_map(fn (int $stars): int => (int) $seller["single_rating_{$stars}"], range(1, 5))); @endphp
<section class="k-liked">
    <h2 class="k-title">{{ translate('how_its_products_are_liked') }}</h2>
    @if ($seller->rating_count > 0)
        <div class="k-liked__sum">
            <b class="k-num">{{ round($seller->average_rating, 1) }}</b>
            <span>@include('admin-views.reviews.partials._stars', ['rating' => $seller->average_rating])
                <a href="{{ $seller['status']!="pending" ? route('admin.vendors.view',['id'=>$seller['id'], 'tab'=>'review']): 'javascript:' }}">{{ translate('reviews') }}: <span class="k-num">{{ number_format($seller->rating_count) }}</span></a></span>
        </div>
        <dl class="k-liked__stars">
            @foreach (range(5, 1) as $stars)
                <div style="--k-share: {{ round($seller["single_rating_{$stars}"] / $most * 100, 1) }}%"><dt aria-label="{{ translate('star') }}: {{ $stars }}"><span class="k-num">{{ $stars }}</span> <x-k.icon name="star" :size="13" /></dt><dd class="k-num">{{ number_format($seller["single_rating_{$stars}"]) }}</dd></div>
            @endforeach
        </dl>
    @else
        <p class="k-liked__none">{{ translate('nobody_has_said_anything_about_its_products_yet') }}</p>
    @endif
</section>
