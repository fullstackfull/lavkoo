{{-- The shop drawn small, page by page, with every place a banner can hang in.
     $as: window (what hangs there now; a place is a filter of the list), choose (the place is picked for the select of the form), seen (the banner that is being made, where it will hang). --}}
@php
    use App\Services\BannerService;

    $sheets = [
        'home-top' => ['name' => translate('the_home_page'), 'parts' => ['bar', 'Main Banner', 'arches', 'Category Section Banner', 'goods', 'Popup Banner']],
        'home-low' => ['name' => translate('further_down_the_home_page'), 'parts' => ['goods', 'Home Promo Banner', 'Main Section Banner', 'goods', 'Footer Banner', 'foot']],
        'category' => ['name' => translate('the_page_of_a_category'), 'parts' => ['bar', 'Category Banner', 'shelves']],
        'brand' => ['name' => translate('the_page_of_a_brand'), 'parts' => ['bar', 'Brand Banner', 'words', 'goods']],
        'theme' => ['name' => translate('where_the_theme_studio_puts_it'), 'parts' => ['Theme Banner']],
    ];
    $goods = ['bar' => 4, 'arches' => 5, 'goods' => 4, 'shelves' => 6, 'words' => 3, 'foot' => 3];
@endphp
<div class="k-plan k-plan--{{ $as }}" @if ($as === 'choose') role="radiogroup" data-k-choose="banner_type_select" aria-labelledby="banner_type_select-name" @endif>
    @foreach ($sheets as $sheet => $drawn)
        @continue(!array_intersect($drawn['parts'], array_keys($bannerTypes)))
        <section class="k-plan__sheet is-{{ $sheet }}">
            <div class="k-plan__page">
                @foreach ($drawn['parts'] as $part)
                    @isset($goods[$part])
                        <i class="k-plan__{{ $part }}" aria-hidden="true">{!! str_repeat('<b></b>', $goods[$part]) !!}</i>
                    @elseif (isset($bannerTypes[$part]))
                        @include('admin-views.banner.partials._spot', ['place' => $part])
                    @endisset
                @endforeach
            </div>
            <h3 class="k-plan__name">{{ $drawn['name'] }}</h3>
        </section>
    @endforeach
</div>
