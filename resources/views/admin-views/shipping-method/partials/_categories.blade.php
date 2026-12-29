{{-- What carrying costs for a product of each category: the category in its arch, and the price it is given under it. --}}
<form action="{{route('admin.business-settings.category-shipping-cost.store')}}" method="POST">
    @csrf
    <ul class="k-arcade">
        @foreach ($allCategoryShippingCost as $key => $item)
            @if ($item->category)
                <li class="k-arcade__one" data-k-line>
                    <img class="k-arcade__arch" src="{{ getStorageImages(path: $item->category->icon_full_url, type: 'backend-category') }}" alt="" width="180" height="150" loading="lazy">
                    <label class="k-arcade__name" for="category-cost-{{ $item->id }}" dir="auto">{{ $item->category->default_name }}</label>
                    <input type="hidden" name="ids[]" value="{{ $item->id }}">
                    <input type="hidden" name="category_ids[]" value="{{ $item->category->id }}">
                    <span class="k-unit">
                        <input type="number" class="form-control" id="category-cost-{{ $item->id }}" data-k-name="{{ $item->category->default_name }}"
                               min="0" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="cost[]" placeholder="0"
                               value="{{ usdToDefaultCurrency(amount: $item->cost) }}">
                        <span class="k-unit__of" aria-hidden="true">{{ getCurrencySymbol(currencyCode: getCurrencyCode()) }}</span>
                    </span>
                    <label class="k-arcade__each"><input class="form-check-input" type="checkbox" name="multiplyQTY[]" value="{{ $item->id }}" data-k-name="{{ $item->category->default_name }}"
                        {{ $item->multiply_qty == 1 ? 'checked' : '' }}> {{ translate('for_every_piece') }}</label>
                </li>
            @endif
        @endforeach
    </ul>
    <x-k.save>
        <x-k.button type="reset">{{ translate('Reset') }}</x-k.button>
        <x-k.button type="submit" variant="primary">{{ translate('save_Changes') }}</x-k.button>
    </x-k.save>
</form>
