{{-- The index at the back of a book: the letters run down the columns, so a letter with one brand takes the room of one brand. As marks, the letters stand beside each other. --}}
@php $directoryId = "lk-brands-{$sectionKey}"; @endphp
@include('theme-sections.partials.heading')
<div class="lk-brands is-{{ $s['style'] }}" data-lk-brands>
    @if ($s['with_search'])
        <label class="lk-brands__find"><span class="sr-only">{{ translate('a_field_to_find_a_brand') }}</span><x-lk.icon name="search" /><input type="search" placeholder="{{ translate('search_brands') }}" autocomplete="off"></label>
    @endif
    @if ($s['letters'] && $brandsByLetter->count() > 1)
        <nav class="lk-brands__letters" aria-label="{{ translate('letters_to_jump_by') }}">
            @foreach ($brandsByLetter->keys() as $letter)<a href="#{{ $directoryId }}-{{ $loop->index }}">{{ $letter }}</a>@endforeach
        </nav>
    @endif
    <div class="lk-brands__index">
    @foreach ($brandsByLetter as $letter => $brandsOfTheLetter)
        <section class="lk-brands__letter" id="{{ $directoryId }}-{{ $loop->index }}">
            <h3>{{ $letter }}</h3>
            <ul>
                @foreach ($brandsOfTheLetter as $brand)
                    <li data-name="{{ mb_strtolower($brand->name) }}"><a href="{{ $brand->slug ? route('brand-products', ['slug' => $brand->slug]) : route('products', ['brand_id' => $brand->id]) }}">
                        @if ($s['style'] === 'logos')<img {{ sizedPicture(getStorageImages(path: $brand->image_full_url, type: 'brand'), sizes: '160px') }} alt="" width="160" height="80" loading="lazy" decoding="async">@endif
                        <bdi>{{ $brand->name }}</bdi>
                    </a></li>
                @endforeach
            </ul>
        </section>
    @endforeach
    </div>
    <p class="lk-brands__none" role="status" hidden>{{ translate('no_brand_has_this_name') }}</p>
</div>
