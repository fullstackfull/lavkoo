{{-- The receipt of a sale at the till, as the counter hands it over: 80 mm of paper, black on white. The till shows it when a sale is done and prints this very element; the page of the sale lays it on the counter. --}}
@php
    use App\Services\Storefront\InvoiceNumberAllocator;
    use App\Services\Storefront\OrderInvoiceIssuer;
    use App\Utils\OrderManager;
    use Milon\Barcode\Facades\DNS1DFacade;

    $summary = OrderManager::getOrderTotalPriceSummary(order: $order);
    $issuerLines = OrderInvoiceIssuer::lines($order);
    $seriesNumber = app(InvoiceNumberAllocator::class)->allocate($order);
    $money = static fn (mixed $amount): string => orderMoney(order: $order, amount: $amount);
    $taxConfig = getTaxModuleSystemTypesConfig();
    $isTaxNamed = ($taxConfig['SystemTaxVat']['is_active'] ?? false) && !$taxConfig['is_included'];
    $company = getWebConfig(name: 'company_name');
@endphp
<article class="k-receipt" dir="{{ session('direction') ?? 'ltr' }}">
    <header>
        <img src="{{ getStorageImages(path: getWebConfig(name: 'company_web_logo') ?? getWebConfig(name: 'company_fav_icon'), type: 'backend-logo') }}" alt="" height="44">
        <h2>{{ $company }}</h2>
        @if ($issuerLines === null)
            <p>{{ getWebConfig(name: 'shop_address') }}</p>
        @else
            @foreach ($issuerLines as $line)
                <p>@if ($line['label'] !== null){{ OrderInvoiceIssuer::wordsOf($line['label']) }}: @endif<bdi>{{ $line['value'] }}</bdi></p>
            @endforeach
        @endif
    </header>

    <dl>
        <div><dt>{{ translate('order_ID') }}</dt><dd class="k-num">{{ $order['id'] }}</dd></div>
        @if ($seriesNumber !== null)<div><dt>{{ translate('invoice_number') }}</dt><dd><bdi>{{ $seriesNumber }}</bdi></dd></div>@endif
        <div><dt>{{ translate('date') }}</dt><dd><span dir="ltr">{{ date('d/m/Y h:i A', strtotime($order['created_at'])) }}</span></dd></div>
        @if ($order->customer)
            <div><dt>{{ translate('customer_name') }}</dt><dd><bdi>{{ $order->customer['f_name'] . ' ' . $order->customer['l_name'] }}</bdi></dd></div>
            @if ($order->customer->id != 0)<div><dt>{{ translate('phone') }}</dt><dd><span dir="ltr">{{ $order->customer['phone'] }}</span></dd></div>@endif
        @endif
    </dl>

    <ol>
        @foreach ($order->details as $detail)
            @continue(!$detail->product)
            @php $chosen = $detail->product->product_type === 'physical' ? array_filter((array) json_decode($detail['variation'] ?? '', true), static fn ($value, $name): bool => !empty($name) && !empty($value), ARRAY_FILTER_USE_BOTH) : []; @endphp
            <li>
                <b><bdi>{{ Str::limit($detail->product['name'], 200) }}</bdi></b>
                @foreach ($chosen as $name => $value)<small><bdi>{{ translate($name) }}: {{ $value }}</bdi></small>@endforeach
                <span><span class="k-num">{{ $detail['qty'] }} × {{ $money($detail['price']) }}</span> <strong class="k-num">{{ $money($detail['price'] * $detail['qty'] - $detail['discount']) }}</strong></span>
                @if ($detail['discount'] > 0)<small>{{ translate('discount') }}: <span class="k-num">{{ $money($detail['discount']) }}</span></small>@endif
            </li>
        @endforeach
    </ol>

    <dl>
        <div><dt>{{ translate('items_Price') }}</dt><dd class="k-num">{{ $money($summary['itemPrice']) }}</dd></div>
        <div><dt>{{ translate('item_discount') }}</dt><dd class="k-num">{{ $money($summary['itemDiscount']) }}</dd></div>
        <div><dt>{{ translate('extra_discount') }}</dt><dd class="k-num">{{ $money($summary['extraDiscount']) }}</dd></div>
        <div><dt>{{ translate('subtotal') }}</dt><dd class="k-num">{{ $money($summary['subTotal']) }}</dd></div>
        @if ($isTaxNamed)<div><dt>{{ translate('VAT') }}</dt><dd class="k-num">{{ $money($summary['taxTotal']) }}</dd></div>@endif
        <div><dt>{{ translate('coupon_discount') }}</dt><dd>@if ($summary['couponDiscount'] > 0)<span dir="ltr">-{{ $money($summary['couponDiscount']) }}</span>@else<span class="k-num">{{ $money(0) }}</span>@endif</dd></div>
        @if ($summary['referAndEarnDiscount'] > 0)<div><dt>{{ translate('referral_discount') }}</dt><dd class="k-num">{{ $money($summary['referAndEarnDiscount']) }}</dd></div>@endif
        <div class="is-total"><dt>{{ translate('total') }}@if ($summary['tax_model'] == 'include') <small>({{ translate('Tax_:_Inc.') }})</small>@endif</dt><dd class="k-num">{{ $money($summary['totalAmount']) }}</dd></div>
    </dl>

    @if (strtolower((string) $order->order_type) === 'pos')
        <dl>
            <div><dt>{{ translate('paid_by') }}</dt><dd>{{ translate($order->payment_method) }}</dd></div>
            <div><dt>{{ translate('Paid_Amount') }}</dt><dd class="k-num">{{ $money($summary['paidAmount']) }}</dd></div>
            <div><dt>{{ translate('Change_Amount') }}</dt><dd class="k-num">{{ $money($summary['changeAmount']) }}</dd></div>
        </dl>
    @endif

    <footer>
        <i aria-hidden="true">{!! DNS1DFacade::getBarcodeSVG((string) $order['id'], 'C128', 1.6, 40, '#000', false) !!}</i>
        <p>{{ translate('thank_you_for_buying._please_visit') }} {{ $company }} <span class="is-again">{{ translate('again') }}</span>.</p>
        <p>{{ translate('Powered_by') }} {{ $company }}, {{ translate('phone') }}: <span dir="ltr">{{ getWebConfig('company_phone') }}</span></p>
    </footer>
</article>
