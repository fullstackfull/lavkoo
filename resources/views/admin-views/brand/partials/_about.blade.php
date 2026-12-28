{{-- What is kept about a brand, read beside the wall. --}}
<div class="k-brand-page">
    <span class="k-brand-page__plate"><img src="{{ $picture }}" alt=""></span>
    <strong dir="auto">{{ $brand['defaultname'] }}</strong>
    <x-k.badge :tone="$brand['status'] ? 'success' : 'neutral'">{{ translate($brand['status'] ? 'seen_in_the_shop' : 'hidden_from_the_shop') }}</x-k.badge>
</div>
<x-k.facts lines :items="[
    [translate('products'), number_format($brand['brand_all_products_count'])],
    [translate('orders'), number_format($brand['order_lines_count'])],
    [translate('text_in_place_of_the_logo'), $brand['image_alt_text']],
    [translate('added_on'), dateForItsReaders($brand['created_at'], 'j M Y, H:i')],
    [translate('Last_Modify'), dateForItsReaders($brand['updated_at'], 'j M Y, H:i')],
]" />
<section class="k-brand-found">
    <h3>{{ translate('how_the_search_engines_show_it') }}</h3>
    @if ($brand->seo?->title || $brand->seo?->description)
        <strong dir="auto">{{ $brand->seo?->title ?: translate('No_meta_title_set.') }}</strong>
        <p dir="auto">{{ $brand->seo?->description ?: translate('No_meta_description_set.') }}</p>
    @else
        <p>{{ translate('nothing_is_written_for_the_search_engines_yet') }}</p>
    @endif
    @if ($brand->seo?->image_full_url['path'] ?? null)
        <img src="{{ getStorageImages(path: $brand->seo->image_full_url, type: 'backend-banner') }}" alt="" loading="lazy">
    @endif
</section>
<a class="k-btn k-btn--primary" href="{{ route('admin.brand.update', $brand['id']) }}">{{ translate('edit_the_brand') }}</a>
