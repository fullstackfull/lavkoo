{{-- A refund request read beside its list. Expects what App\Services\Refund\RefundAtAGlance::of() answers. --}}
@php
    use App\Utils\Helpers;

    $isTurnedDown = $refund['status'] === 'rejected';
    $way = $isTurnedDown ? ['pending', 'rejected'] : ['pending', 'approved', 'refunded'];
    $reached = (int) array_search($refund['status'], $way, true);
    $sums = array_filter([
        'subtotal' => $summary['sub_total'],
        'coupon_discount' => $summary['coupon_discount'],
        'referral_discount' => $summary['referral_discount'],
        'discount_given_at_the_till' => $summary['cashier_discount'],
    ]);
    $pictures = $refund->images_full_url;
    $note = $isTurnedDown ? $refund['rejected_note'] : $refund['approved_note'];
@endphp
<div class="k-glance">
    <header class="k-glance__lead">
        <strong class="k-glance__figure k-num">{{ orderMoney(order: $refund, amount: $refund->amount) }}</strong>
        <p class="k-glance__when">{{ dateForItsReaders($refund['created_at'], 'l j F Y, g:i A') }}</p>
    </header>

    <ol class="k-stages{{ $isTurnedDown ? ' has-left' : '' }}">
        @foreach ($way as $place)
            <li class="k-stages__stage {{ match (true) {
                $place === 'rejected' => 'is-left',
                $loop->index < $reached, $place === 'refunded' && $loop->index === $reached => 'is-done',
                $loop->index === $reached => 'is-now',
                default => '',
            } }}" @if ($loop->index === $reached) aria-current="step" @endif>
                <i class="k-mark {{ $loop->index > $reached ? '' : ['pending' => 'k-mark--waiting', 'approved' => 'k-mark--confirmed', 'refunded' => 'k-mark--delivered', 'rejected' => 'k-mark--gone'][$place] }}" aria-hidden="true"></i>
                <span>{{ translate($place) }}</span>
            </li>
        @endforeach
    </ol>

    <section class="k-glance__part">
        <h3 class="k-glance__title">{{ translate('Product') }}</h3>
        <ul class="k-glance__lines">
            <li>
                <img src="{{ getStorageImages(path: $line['image'], type: 'backend-product') }}" alt="" width="56" height="56" loading="lazy">
                <span class="k-glance__name">
                    {{ $line['name'] }}
                    @if ($line['variant'])<small>{{ $line['variant'] }}</small>@endif
                </span>
                <span class="k-glance__many k-num">× {{ $line['quantity'] }}</span>
                <span class="k-num">{{ orderMoney(order: $refund->orderDetails, amount: $line['total']) }}</span>
            </li>
        </ul>
        <dl class="k-glance__sums">
            @foreach ($sums as $label => $amount)
                <div>
                    <dt>{{ translate($label) }}</dt>
                    <dd class="k-num">{{ orderMoney(order: $refund->orderDetails, amount: $amount) }}</dd>
                </div>
            @endforeach
            <div class="is-total">
                <dt>{{ translate('refundable_amount') }}</dt>
                <dd class="k-num">{{ orderMoney(order: $refund, amount: $refund->quantity ? $refund->amount : $summary['total_refundable_amount']) }}</dd>
            </div>
        </dl>
    </section>

    <section class="k-glance__part">
        <h3 class="k-glance__title">{{ translate('refund_reason') }}</h3>
        <blockquote class="k-glance__words">{{ $refund['refund_reason'] }}</blockquote>
        @if ($pictures)
            <ul class="k-glance__pictures">
                @foreach ($pictures as $picture)
                    <li><img src="{{ getStorageImages(path: $picture, type: 'backend-basic') }}" alt="" width="76" height="76" loading="lazy"></li>
                @endforeach
            </ul>
        @endif
    </section>

    <dl class="k-glance__facts">
        <div>
            <dt>{{ translate('customer') }}</dt>
            <dd>
                @if ($refund->customer)
                    @if (Helpers::module_permission_check('people'))
                        <a href="{{ route('admin.customer.view', [$refund->customer->id]) }}">{{ $refund->customer->f_name . ' ' . $refund->customer->l_name }}</a>
                    @else
                        {{ $refund->customer->f_name . ' ' . $refund->customer->l_name }}
                    @endif
                @else
                    {{ translate('Customer_not_found!') }}
                @endif
            </dd>
        </div>
        <div>
            <dt>{{ translate('Order') }}</dt>
            <dd><a class="k-num" href="{{ route('admin.orders.details', ['id' => $refund['order_id']]) }}">{{ $refund['order_id'] }}</a></dd>
        </div>
        @if ($note)
            <div>
                <dt>{{ translate($refund['status']) }}</dt>
                <dd>{{ $note }}</dd>
            </div>
        @endif
    </dl>
</div>
