{{-- The first eight departments as the arcade of the house. --}}
@if ($categories->count() > 0)
    <section class="tbs is-home">
        <div class="container">
            @include('theme-sections.partials.heading', ['s' => [], 'head' => ['title' => translate('categories'), 'way' => route('categories')]])
            <div class="ml-grid ml-cats--tiles">
                @foreach ($categories->take(8) as $category)
                    <a href="{{ route('category-products', ['slug' => $category->wordInItsAddress()]) }}" class="ml-cat-tile ml-reveal">
                        <span class="ml-cat__art" aria-hidden="true"><img {{ sizedPicture(getStorageImages(path: $category->icon_full_url, type: 'category'), sizes: 'auto, (max-width: 767.98px) 46vw, 300px') }} alt="" width="400" height="400" loading="lazy" decoding="async"></span>
                        <span class="ml-cat__name">{{ $category->name }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif
