{{-- The mark of a gateway on its plate. What is done by hand has a sign, and a provider without a drawing is called by its first letter. --}}
@php
    use App\Enums\Payments\PaymentMethodKind;

    $mark = $gateway->logo ?? 'public/assets/back-end/img/modal/payment-methods/' . $gateway->key . '.png';
    $sign = $gateway->standing->mayStartAPayment() ? null : match ($gateway->methods[0] ?? null) {
        PaymentMethodKind::CASH_ON_DELIVERY => 'cash',
        PaymentMethodKind::MANUAL_TRANSFER => 'bank',
        PaymentMethodKind::SHOP_WALLET => 'wallet',
        default => null,
    };
@endphp
<span class="k-pay-mark" aria-hidden="true">
    @if (is_file(base_path($mark)))<img src="{{ dynamicAsset(path: $mark) }}" alt="" loading="lazy">@elseif ($sign)<x-k.icon :name="$sign" :size="28" />@else<b>{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</b>@endif
</span>
