{{-- What customers wrote in approved reviews and nothing else. The first voice stands large on a lit stage, the others are quiet beside it; `wall` lets them stand as long as they
     are, `compact` gives each one line. --}}
@php
    $reviews = $__resolver->testimonials((int) ($s['limit'] ?? 3), (int) ($s['min_rating'] ?? 4));
    $quoteStyle = $s['style'] ?? 'cards';
    // One or two beside each other stand under the first voice; from the fourth on, the quiet ones share the room beside it.
    $across = (int) ($s['columns'] ?? 3);
    $stand = $quoteStyle !== 'cards' || $across === 3 || $reviews->count() < 2 ? '' : ($across < 3 ? 'is-over' : 'is-wide');
    $beside = max(1, min($across - 2, $reviews->count() - 1));
@endphp
@if ($reviews->isNotEmpty())
    @include('theme-sections.partials.heading', ['head' => ['eyebrow' => translate('customer_voices')]])
    <div class="ml-quotes ml-quotes--{{ $quoteStyle }} {{ $reviews->count() === 1 ? 'is-alone' : '' }} {{ $stand }}"@if ($stand === 'is-wide') style="--lk-beside:{{ $beside }};--lk-share:{{ round(9 / $beside, 2) }}fr"@endif>
        @foreach ($reviews as $review)
            @php
                $reviewer = trim(($review->customer->f_name ?? '') . ' ' . ($review->customer->l_name ?? '')) ?: translate('a_customer');
                $isFirst = $loop->first && $quoteStyle === 'cards';
            @endphp
            <article class="ml-quote ml-reveal {{ $isFirst ? 'is-lit' : '' }}" @if ($isFirst) data-lk-scheme="dark" @endif data-delay="{{ $loop->index % 6 }}">
                <x-lk.stars :value="max(1, min(5, (int) $review->rating))" />
                <p dir="auto">{{ Str::limit($review->comment, $isFirst ? 320 : ($quoteStyle === 'compact' ? 110 : 190)) }}</p>
                <div class="ml-quote__who">
                    <b dir="auto">{{ $reviewer }}</b>
                    @if ($review->product?->name)<a href="{{ route('product', $review->product->slug) }}">{{ Str::limit($review->product->name, 44) }}</a>@endif
                </div>
            </article>
        @endforeach
    </div>
@endif
