{{-- Every kind of the product on one line: what it is, its price, its code and what is left of it. The first line writes into all of them. --}}
@php $sign = getCurrencySymbol(currencyCode: getCurrencyCode()); @endphp
<div class="k-matrix" data-k-matrix data-k-stock="{{ translate('stock') }}">
    <div class="k-matrix__all">
        <span>{{ translate('the_same_for_every_one') }}</span>
        <div class="k-unit"><input type="number" min="0" step="{{ smallestUnitOfTheDefaultCurrency() }}" class="form-control" data-k-all="price_" inputmode="decimal" placeholder="{{ translate('Price') }}" aria-label="{{ translate('Price') }}" form="k-of-no-form"><span class="k-unit__of" data-k-sign>{{ $sign }}</span></div>
        <input type="number" min="{{ $least }}" max="100000" step="1" class="form-control" data-k-all="qty_" inputmode="numeric" placeholder="{{ translate('stock') }}" aria-label="{{ translate('stock') }}" form="k-of-no-form">
        <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-k-write-all disabled>{{ translate('write_it_in') }}</button>
    </div>
    <table class="k-table physical_product_show">
        <thead>
        <tr>
            <th>{{ translate('kind_of_it') }}</th>
            <th>{{ translate('Price') }}</th>
            <th>{{ translate('SKU') }}</th>
            <th>{{ translate('stock') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($combinations as $combination)
            @php $type = $combination['type']; @endphp
            <tr>
                <td class="k-matrix__kind">
                    <button type="button" class="k-matrix__name" data-k-kind="{{ $type }}" aria-expanded="false">{{ str_replace('-', ' ', $type) }}</button>
                    <input type="hidden" value="{{ $type }}" name="type[]">
                </td>
                <td data-label="{{ translate('Price') }}">
                    <div class="k-unit">
                        <input type="number" name="price_{{ $combination['type'] }}" value="{{ $prefill ? $prefill->amount($combination['price']) : $combination['price'] }}" min="0" step="{{ smallestUnitOfTheDefaultCurrency() }}"
                               class="form-control" inputmode="decimal" required placeholder="100" aria-label="{{ translate('Price') }}: {{ $type }}">
                        <span class="k-unit__of" data-k-sign>{{ $sign }}</span>
                    </div>
                </td>
                <td data-label="{{ translate('SKU') }}">
                    <input type="text" name="sku_{{ $combination['type'] }}" value="{{ $combination['sku'] }}" class="form-control store-keeping-unit" dir="ltr" required aria-label="{{ translate('SKU') }}: {{ $type }}">
                </td>
                <td data-label="{{ translate('stock') }}">
                    <input type="number" name="qty_{{ $combination['type'] }}" value="{{ $prefill ? $prefill->figure($combination['qty']) : $combination['qty'] }}" min="{{ $least }}" max="100000" step="1"
                           class="form-control" inputmode="numeric" placeholder="5" required aria-label="{{ translate('stock') }}: {{ $type }}">
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
