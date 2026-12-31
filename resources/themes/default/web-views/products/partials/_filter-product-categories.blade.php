{{-- The departments and what stands under them, three deep, each a link to its own page. The one that is open shows its own. --}}
@php
    $__places = ['category_id', 'sub_category_id', 'sub_sub_category_id'];
    $__open = array_map(static fn (string $name): int => (int) (is_scalar(request($name)) ? request($name) : 0), $__places);
    $__offer = array_filter(['offer_type' => $data['offer_type'] ?? '']);
    $__to = fn ($one, int $deep): string => match (true) {
        ($dataFrom ?? '') === 'vendors' => app(\App\Services\Storefront\ChosenFilters::class)->addressWith(request: request(), chosen: [$__places[$deep] => $one['id']], instead: $__places),
        ($dataFrom ?? '') === 'shop-view' && isset($shopSlug) => route('vendor-shop', ['slug' => $shopSlug, $__places[$deep] => $one['id'], 'data_from' => 'category'] + $__offer),
        ($dataFrom ?? '') === 'flash-deals' => route('flash-deals', ['id' => $deal['id'] ?? ($web_config['flash_deals']['id'] ?? 0), $__places[$deep] => $one['id'], 'data_from' => 'category']),
        default => route('category-products', ['slug' => $one->wordInItsAddress()] + $__offer),
    };
    $__holds = fn ($one, int $deep): bool => $__open[$deep] === (int) $one['id'] || ($deep < 2 && $one->childes->contains(fn ($child): bool => $__open[$deep + 1] === (int) $child['id'] || ($deep < 1 && $child->childes->contains('id', $__open[2]))));
@endphp
@if (count($productCategories) > 0)
    <fieldset class="lk-narrow__part">
        <legend>{{ translate('categories') }}</legend>
        <ul class="lk-narrow__tree" id="shop-categories" data-lk-more="8">
            @foreach ($productCategories as $category)
                @php($__shown = $__holds($category, 0))
                <li @class(['is-open' => $__shown])>
                    <a href="{{ $__to($category, 0) }}" data-lk-keeps @if ($__open[0] === (int) $category['id']) aria-current="true" @endif>
                        <img loading="lazy" width="32" height="40" {{ sizedPicture(getStorageImages(path: $category->icon_full_url, type: 'category'), sizes: '32px') }} alt=""><span dir="auto">{{ $category['name'] }}</span>
                    </a>
                    @if ($category->childes->isNotEmpty())
                        <button type="button" data-lk-unfold aria-expanded="{{ $__shown ? 'true' : 'false' }}" aria-controls="collapse-{{ $category['id'] }}" aria-label="{{ translate('sub_categories') }}: {{ $category['name'] }}"><x-lk.icon name="chevron-down" /></button>
                        <ul id="collapse-{{ $category['id'] }}">
                            @foreach ($category->childes as $child)
                                @php($__shownChild = $__holds($child, 1))
                                <li @class(['is-open' => $__shownChild])>
                                    <a href="{{ $__to($child, 1) }}" data-lk-keeps @if ($__open[1] === (int) $child['id']) aria-current="true" @endif><span dir="auto">{{ $child['name'] }}</span></a>
                                    @if ($child->childes->isNotEmpty())
                                        <button type="button" data-lk-unfold aria-expanded="{{ $__shownChild ? 'true' : 'false' }}" aria-controls="collapse-{{ $child['id'] }}" aria-label="{{ translate('sub_categories') }}: {{ $child['name'] }}"><x-lk.icon name="chevron-down" /></button>
                                        <ul id="collapse-{{ $child['id'] }}">
                                            @foreach ($child->childes as $subSubCategory)
                                                <li><a href="{{ $__to($subSubCategory, 2) }}" data-lk-keeps @if ($__open[2] === (int) $subSubCategory['id']) aria-current="true" @endif><span dir="auto">{{ $subSubCategory['name'] }}</span></a></li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
        @if (count($productCategories) > 8)<button type="button" class="lk-narrow__more" data-lk-more-of aria-expanded="false" data-less="{{ translate('show_less') }}">{{ translate('show_all') }}: <bdi>{{ count($productCategories) }}</bdi></button>@endif
    </fieldset>
@endif
