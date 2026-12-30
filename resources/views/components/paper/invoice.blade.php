{{-- The A4 invoice of an order, as mPDF prints it: who sold, who bought, where it goes, the goods line by line, the sums, and room for a stamp. The credit notes of the order follow on sheets of their own.
    The customer, the shop and the platform hold the same paper. $isCustomers says that a customer opened it, whose money is written as the website writes it; $billing and $shipping are the order's own copies of its addresses;
    $currency is named beside the total where that reader is told it and the amount does not name it itself; $customs prints the duty as it was quoted. --}}
@props(['order', 'isCustomers' => false, 'settings' => [], 'billing' => null, 'shipping' => null, 'currency' => null, 'customs' => false])
@php
    use App\Services\Pos\WholeCoinsOfATillSale;
    use App\Services\Shipping\CustomsDutyQuote;
    use App\Services\Shipping\OrderCustomsQuote;
    use App\Services\Storefront\InvoiceNumberAllocator;
    use App\Utils\OrderManager;

    $billing = empty((array) $billing) ? null : (object) $billing;
    $shipping = empty((array) $shipping) ? null : (object) $shipping;
    $isRightToLeft = isReadFromTheRight();
    $summary = WholeCoinsOfATillSale::in(order: $order, sums: OrderManager::getOrderTotalPriceSummary(order: $order));
    $money = static fn (mixed $amount): string => $isCustomers
        ? (string) webCurrencyConverter(amount: $amount)
        : setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode());
    $inWords = static fn (?string $key): string => ucfirst(translateIfKnown(str_replace('_', ' ', (string) $key)));
    $numbers = app(InvoiceNumberAllocator::class);
    $invoiceNumber = $numbers->allocate($order);
    $name = translate('Invoice') . ' ' . ($invoiceNumber ?? $order->id);
    $isTillSale = strtolower((string) $order->order_type) === 'pos';
    $customer = $order->customer;
    $isCustomerKnown = $customer && $customer['id'] != 0;
    $customerName = match (true) {
        (bool) $order->is_guest => translate('guest_User'),
        $isTillSale && $customer !== null && !$isCustomerKnown => translate('walk_in_customer'),
        $customer !== null => nameForItsReaders(trim($customer['f_name'] . ' ' . $customer['l_name'])),
        $isTillSale => translate('walking_customer'),
        default => translate('name_not_found'),
    };
    $vendorTaxNumber = $order['seller_is'] !== 'admin' ? $order['seller']?->gst : null;

    $terms = trim((string) ($settings['terms_and_condition'] ?? ''));
    $areTermsShort = mb_strlen($terms) <= 160;

    $edit = $order['edited_status'] == 1 ? $order->latestEditHistory : null;
    $isDuePaid = $edit?->order_due_payment_status === 'paid';
    $isReturned = $edit?->order_return_payment_status === 'returned';
    $customsQuote = $customs ? OrderCustomsQuote::of($order->id) : null;

    $total = $money($summary['totalAmount']);
    $nameOfTheTotal = translate('invoice_total') . ($currency && !str_contains($total, $currency) ? ' ' . $currency : '');
    $facts = [translate('Order_ID') => $order->id, translate('order_date') => dateForItsReaders($order['created_at'], 'j F Y')]
        + ($invoiceNumber !== null ? [translate('issued_on') => dateForItsReaders($numbers->issuedAt($order), 'j F Y')] : [])
        + [translate('Status') => $inWords($order->order_status)]
        + ($vendorTaxNumber !== null ? [translate('seller_tax_number') => $vendorTaxNumber] : []);

    $taken = [translate('Item_Discount') => $summary['itemDiscount']]
        + ($order->order_type != 'default_type' ? [translate('extra_Discount') => $summary['extraDiscount']] : []);
    $takenLater = [translate('Coupon_discount') => $summary['couponDiscount']]
        + ($summary['referAndEarnDiscount'] > 0 ? [translate('referral_discount') => $summary['referAndEarnDiscount']] : []);

    $afterTheTotal = $isTillSale ? [[translate('Paid_Amount'), $summary['paidAmount']]] : [];
    if ($edit && $edit->order_due_amount > 0) {
        array_push($afterTheTotal, ...($isDuePaid
            ? [
                [translate('Paid_Amount'), $edit->order_amount - $edit->order_due_amount],
                [translate('Due_Amount_Paid_By') . ' ' . $inWords($edit->order_due_payment_method), $edit->order_due_amount],
                [translate('Total_Paid_Amount'), $edit->order_amount],
            ]
            : [[translate('Due_Amount') . ' (' . $inWords($edit->order_due_payment_status) . ')', $edit->order_due_amount]]));
    }
    if ($edit && $edit->order_return_amount > 0) {
        array_push($afterTheTotal, ...($isReturned
            ? [
                [translate('Paid_Amount'), $edit->order_amount + $edit->order_return_amount],
                [translate('Returned_By') . ' ' . $inWords($edit->order_return_payment_method), $edit->order_return_amount],
            ]
            : [[translate('Amount_To_Return') . ' (' . $inWords($edit->order_return_payment_status) . ')', $edit->order_return_amount]]));
    }
    if ($isTillSale) {
        $afterTheTotal[] = [translate('change_amount'), $summary['changeAmount']];
    }
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $isRightToLeft ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $name }}</title>
    <x-paper.invoice-style sheet="A4"/>
</head>
<body dir="{{ $isRightToLeft ? 'rtl' : 'ltr' }}">
<x-paper.invoice-foot :name="$name"/>
<div class="deed">
    <x-paper.invoice-head :title="translate('Invoice')" :order="$order"/>
    <x-paper.strip :facts="$facts" :sum="[$nameOfTheTotal => $total]"/>

    <table class="deed-parties">
        <tr>
            <td width="{{ $billing ? 34 : 50 }}%"><x-paper.issuer :order="$order" :settings="$settings"/></td>
            @if ($billing)
                <td width="33%"><x-paper.party :heading="translate('Billing_address')" :address="$billing"/></td>
            @endif
            <td class="is-last">
                @if ($shipping)
                    <x-paper.party :heading="translate('shipping_Address')" :address="$shipping"/>
                @else
                    <div class="deed-quiet">{{ translate('Customer_Info') }}</div>
                    <div class="deed-strong">{{ $customerName }}</div>
                    @if ($isCustomerKnown)
                        <div><span dir="ltr">{{ $customer['email'] }}</span></div>
                        <div><span dir="ltr">{{ $customer['phone'] }}</span></div>
                    @endif
                @endif
            </td>
        </tr>
    </table>

    <table class="deed-goods" repeat_header="1">
        <thead>
            <tr>
                <th width="5%"></th>
                <th width="45%">{{ translate('Item_Description') }}</th>
                <th width="10%" class="is-middle">{{ translate('Qty') }}</th>
                <th width="20%" class="is-end">{{ translate('Unit_Price') }}</th>
                <th width="20%" class="is-end">{{ translate('Total') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->details as $line)
                @php
                    $sold = $line->productAllStatus ?? json_decode($line->product_details);
                @endphp
                <tr>
                    <td><span class="deed-quiet">{{ $loop->iteration }}</span></td>
                    <td>
                        <span class="deed-strong">{{ $sold?->name }}</span>
                        @if ($line['variant'])
                            <br><span class="deed-quiet">{{ translate('variation') }} {{ $line['variant'] }}</span>
                        @endif
                    </td>
                    <td class="is-middle">{{ $line->qty }}</td>
                    <td class="is-end" dir="ltr">{{ $money($line['price']) }}</td>
                    <td class="is-end" dir="ltr">{{ $money($line['price'] * $line['qty']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="deed-close">
        <tr>
            <td width="42%">
                <div class="deed-quiet">{{ translate('Payment_Info') }}</div>
                <div class="deed-strong">{{ $inWords($order->payment_method) }}</div>
                <div><span class="deed-quiet">{{ translate('payment_status') }}</span> {{ $order->payment_status === 'paid' ? translate('paid') : translate('unpaid') }}</div>
                @if (!empty($order->transaction_ref))
                    <div><span class="deed-quiet">{{ translate('reference_ID') }}</span> <span dir="ltr">{{ $order->transaction_ref }}</span></div>
                @endif
                @foreach ($order->offlinePayments?->payment_info ?? [] as $field => $said)
                    @if (isset($said) && $field !== 'method_id')
                        <div><span class="deed-quiet">{{ $inWords($field) }}</span> {{ $said }}</div>
                    @endif
                @endforeach
                @if (in_array($edit?->order_due_payment_status, ['paid', 'cash_on_delivery'], true))
                    <br>
                    <div class="deed-quiet">{{ translate('Another_Payment_Info') }}</div>
                    <div><span class="deed-strong">{{ $inWords($edit->order_due_payment_method) }}</span> <span dir="ltr">{{ $money($edit->order_due_amount) }}</span></div>
                    <div><span class="deed-quiet">{{ translate('Status') }}</span> {{ $inWords($edit->order_due_payment_status) }}</div>
                @elseif ($isReturned)
                    <br>
                    <div class="deed-quiet">{{ translate('Amount_to_be_returned') }}</div>
                    <div>{{ translate('After_editing_your_product_list_you_will_return_') }} <span dir="ltr">{{ $money($edit->order_return_amount) }}</span></div>
                @endif
                @if ($order['edited_status'] == 1)
                    <br>
                    <div>{{ translate('Total_bill_has_been_updated_after_the_edits') }}</div>
                @endif
                @if ($order['payment_method'] === 'cash_on_delivery' && $order['bring_change_amount'] > 0)
                    <br>
                    <div>{{ translate('please_ensure_the_deliveryman_has') }} <span class="deed-strong" dir="ltr">{{ amountWithCode(amount: $order['bring_change_amount'], currencyCode: $order['bring_change_amount_currency']) }}</span> {{ translate('in_change_ready_for_the_customer') }}</div>
                @endif
                <x-paper.stamp/>
                <br><span class="deed-strong">{{ translate('Thanks_for_the_purchase') }}</span>
                @if ($terms !== '' && $areTermsShort)
                    <br><br><span class="deed-quiet">{{ translate('terms_&_Conditions') }}</span><br>{{ $terms }}
                @endif
            </td>
            <td width="10%"></td>
            <td width="48%">
                <table class="deed-sums">
                    <tr>
                        <td>{{ translate('Total_Item_Price') }}</td>
                        <td class="is-end" dir="ltr">{{ $money($summary['itemPrice']) }}</td>
                    </tr>
                    @foreach ($taken as $what => $amount)
                        <tr>
                            <td>{{ $what }}</td>
                            <td class="is-end" dir="ltr">{{ $amount > 0 ? '-' : '' }}{{ $money($amount) }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <td>{{ translate('Subtotal') }}</td>
                        <td class="is-end" dir="ltr">{{ $money($summary['subTotal']) }}</td>
                    </tr>
                    @foreach ($takenLater as $what => $amount)
                        <tr>
                            <td>{{ $what }}</td>
                            <td class="is-end" dir="ltr">{{ $amount > 0 ? '-' : '' }}{{ $money($amount) }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <td>{{ translate('Tax_fee') }}</td>
                        <td class="is-end" dir="ltr">{{ $money($summary['taxTotal']) }}</td>
                    </tr>
                    @include('partials.order._kept-tax-row', ['order' => $order])
                    {{-- Customs duty as it was quoted on the day of the order (H1-09). A route nobody had a rule for prints the sentence saying so and never a zero: "not quoted" is what was decided. --}}
                    @if ($customsQuote && $customsQuote->kind !== CustomsDutyQuote::NONE)
                        <tr>
                            <td>
                                {{ translate('customs_duty') }}
                                @if ($customsQuote->noticeKey())
                                    <br><span class="deed-quiet">{{ translate($customsQuote->noticeKey()) }}</span>
                                @endif
                            </td>
                            <td class="is-end">
                                @if ($customsQuote->isPayable())
                                    <span dir="ltr">{{ $money($customsQuote->amount) }}</span>
                                @else
                                    &mdash;
                                @endif
                            </td>
                        </tr>
                    @endif
                    @if ($order->order_type == 'default_type' && $order->is_shipping_free != 1)
                        <tr>
                            <td>{{ translate('shipping_Fee') }}</td>
                            <td class="is-end" dir="ltr">{{ $money($summary['shippingTotal']) }}</td>
                        </tr>
                    @endif
                    <tr class="deed-total">
                        <td>
                            <span class="deed-strong">{{ translate('Total') }}</span>
                            @if ($summary['tax_model'] == 'include')
                                <span class="deed-quiet">({{ translate('Tax_:_Inc.') }})</span>
                            @endif
                        </td>
                        <td class="is-end"><span class="deed-sum" dir="ltr">{{ $money($summary['totalAmount']) }}</span></td>
                    </tr>
                    @foreach ($afterTheTotal as [$what, $amount])
                        <tr>
                            <td>{{ $what }}</td>
                            <td class="is-end" dir="ltr">{{ $money($amount) }}</td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>

    @if ($terms !== '' && !$areTermsShort)
        <div class="deed-thanks">
            <div class="deed-quiet">{{ translate('terms_&_Conditions') }}</div>
            <div>{{ $terms }}</div>
        </div>
    @endif
</div>
@include('partials.invoice._credit-notes', ['sheetOfTheNote' => 'note', 'invoiceSettings' => $settings])
</body>
</html>
