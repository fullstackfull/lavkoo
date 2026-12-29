@if (count($category['products']) > 0)
    @php($sectionBanners = ($categorySectionBanners ?? collect())->get($category['id'], collect()))
    {{-- The banners of the category stand above its products; the apps draw the same records with their picture for the phone. --}}
    @if ($sectionBanners->count() > 0)
        <section class="tbs is-home is-before-its-shelf">
            <div class="container">
                @include('web-views.partials._banner-grid', ['banners' => $sectionBanners, 'fallbackUrl' => route('category-products', ['slug' => $category->wordInItsAddress()])])
            </div>
        </section>
    @endif
    @include('web-views.partials._home-shelf', ['id' => 'category-' . $category['id'], 'title' => $category['name'], 'way' => route('category-products', ['slug' => $category->wordInItsAddress()]), 'products' => $category['products']->take(8)])
@endif
