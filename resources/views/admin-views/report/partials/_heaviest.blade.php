{{-- The goods that sold most, standing on the shelf: each on a plinth as high as the pieces that went. Asked for with $heaviest and $counted, the word for the count. --}}
@if (count($heaviest))
    <ol class="k-heaviest" style="--k-many: {{ count($heaviest) }}" aria-label="{{ translate('what_sold_the_most') }}">
        @foreach ($heaviest as $line)
            <li style="--k-share: {{ $line['share'] }}">
                <a href="{{ route('admin.products.view', ['addedBy' => $line['product']['added_by'] == 'seller' ? 'vendor' : 'in-house', 'id' => $line['product']['id']]) }}" data-k-tip="{{ $line['product']->nameForItsReader() }}" data-k-tip-note="{{ $counted }}: {{ number_format($line['pieces']) }}">
                    <span class="k-heaviest__place">
                        <img src="{{ getStorageImages(path: $line['product']->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy">
                        <i aria-hidden="true"></i>
                    </span>
                    <b class="k-num">{{ number_format($line['pieces']) }}</b>
                    <span class="k-heaviest__name" dir="auto">{{ $line['product']->nameForItsReader() }}</span>
                </a>
            </li>
        @endforeach
    </ol>
@else
    <x-k.empty scene="shelf" :title="translate('nothing_was_sold_from_these_products')" :text="translate('choose_a_longer_period_to_see_more')" />
@endif
