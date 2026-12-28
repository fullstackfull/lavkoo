{{-- The account the shop is paid into, as its card. Expects `seller`. --}}
@php $known = array_filter([$seller['bank_name'], $seller['holder_name'], $seller['branch'], $seller['account_no']]); @endphp
<section class="k-bank">
    <h2 class="k-title">{{ translate('where_its_money_goes') }}</h2>
    @if ($known)
        <dl class="k-plate-card">
            <div class="is-bank"><dt class="visually-hidden">{{ translate('bank_name') }}</dt><dd dir="auto">{{ $seller['bank_name'] ?? translate('no_data_found') }}</dd></div>
            <div class="is-number"><dt class="visually-hidden">{{ translate('A/C_No') }}</dt><dd class="k-num">{{ $seller['account_no'] ?? '-' }}</dd></div>
            <div><dt>{{ translate('holder_name') }}</dt><dd dir="auto">{{ $seller['holder_name'] ?? '-' }}</dd></div>
            <div><dt>{{ translate('branch') }}</dt><dd dir="auto">{{ $seller['branch'] ?? '-' }}</dd></div>
        </dl>
    @else
        <div class="k-plate-card is-none"><p>{{ translate('the_shop_has_not_named_an_account_yet') }}</p></div>
    @endif
</section>
