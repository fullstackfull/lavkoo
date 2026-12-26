@php $directoryId = "lk-brands-{$sectionKey}"; @endphp
@include('theme-sections.partials.heading')
<div class="lk-brands is-{{ $s['style'] }}" data-lk-brands>
    @if ($s['with_search'])
        <label class="lk-brands__find"><span class="sr-only">{{ translate('a_field_to_find_a_brand') }}</span><input type="search" placeholder="{{ translate('search_brands') }}" autocomplete="off"></label>
    @endif
    @if ($s['letters'] && $brandsByLetter->count() > 1)
        <nav class="lk-brands__letters" aria-label="{{ translate('letters_to_jump_by') }}">
            @foreach ($brandsByLetter->keys() as $letter)<a href="#{{ $directoryId }}-{{ $loop->index }}">{{ $letter }}</a>@endforeach
        </nav>
    @endif
    @foreach ($brandsByLetter as $letter => $brandsOfTheLetter)
        <section class="lk-brands__letter" id="{{ $directoryId }}-{{ $loop->index }}">
            <h3>{{ $letter }}</h3>
            <ul>
                @foreach ($brandsOfTheLetter as $brand)
                    <li data-name="{{ mb_strtolower($brand->name) }}"><a href="{{ $brand->slug ? route('brand-products', ['slug' => $brand->slug]) : route('products', ['brand_id' => $brand->id]) }}">
                        @if ($s['style'] === 'logos')<img src="{{ getStorageImages(path: $brand->image_full_url, type: 'brand') }}" alt="" loading="lazy">@endif
                        <span>{{ $brand->name }}</span>
                    </a></li>
                @endforeach
            </ul>
        </section>
    @endforeach
    <p class="lk-brands__none" role="status" hidden>{{ translate('no_brand_has_this_name') }}</p>
</div>
