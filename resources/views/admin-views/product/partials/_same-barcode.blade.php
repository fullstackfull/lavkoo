{{-- Who else sells the article of this barcode, for whoever decides about the product. --}}
@inject('sameBarcode', 'App\Services\Catalog\TheSameBarcodeElsewhere')
@foreach ($sameBarcode->of(product: $product) as $other)
    @if ($loop->first)
        <div><dt>{{ translate('the_same_barcode_is_on') }}</dt><dd>
    @endif
    <a href="{{ route('admin.products.view', [$other['shop'] === null ? 'in-house' : 'vendor', $other['id']]) }}"><bdi>{{ $other['name'] }}</bdi></a> <small><bdi>{{ $other['shop'] ?? translate('the_shop_itself') }}</bdi></small>@if (!$loop->last)<br>@endif
    @if ($loop->last)
        </dd></div>
    @endif
@endforeach
