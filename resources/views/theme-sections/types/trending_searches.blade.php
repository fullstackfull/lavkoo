{{-- What customers typed into the search box, already filtered of bots and staff by the analytics rollup, or the phrases the merchant wrote: those have no number beside them. --}}
@include('theme-sections.partials.heading')
@if (($s['style'] ?? 'chips') === 'ranked')
    <ol class="ml-trend ml-reveal">
        @foreach ($searchTerms as $term)
            <li>
                <a href="{{ $term->link ?? route('products', ['name' => $term->term, 'data_from' => 'search']) }}">
                    <span class="ml-trend__rank" aria-hidden="true">{{ $loop->iteration }}</span>
                    <bdi class="ml-trend__term">{{ $term->term }}</bdi>
                    @if ($term->searches !== null)<span class="ml-trend__count">{{ number_format($term->searches) }}</span>@endif
                </a>
            </li>
        @endforeach
    </ol>
@else
    <div class="ml-cat-chips ml-reveal">
        @foreach ($searchTerms as $term)
            <a class="ml-chip" href="{{ $term->link ?? route('products', ['name' => $term->term, 'data_from' => 'search']) }}"><x-lk.icon name="search" size="16" /><bdi>{{ $term->term }}</bdi></a>
        @endforeach
    </div>
@endif
