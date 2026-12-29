{{-- The way to the window that deletes: what leaves with this category, and what has to move first. --}}
<button type="button" class="k-round k-round--small k-leave" data-bs-toggle="modal" data-bs-target="#k-leaving" data-k-leave="{{ $category['id'] }}"
        data-name="{{ $category['defaultname'] }}" data-picture="{{ $picture }}" data-products="{{ $products }}" data-subs="{{ $subs ?? 0 }}" data-thirds="{{ $thirds ?? 0 }}" data-above="{{ $above['defaultname'] ?? '' }}" data-above-picture="{{ ($above ?? null) ? category_icon_url($above) : '' }}"
        aria-label="{{ translate('delete') }}: {{ $category['defaultname'] }}" data-k-tip="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></button>
