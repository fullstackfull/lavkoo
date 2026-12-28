{{-- One customer whose basket still stands, to be ticked. Pass $customer. --}}
@php
    $name = $customer['name'] ?: translate('customer') . ' #' . $customer['customer_id'];
    $says = [
        'customer.full_name' => $customer['name'], 'customer.f_name' => $customer['f_name'], 'customer.l_name' => $customer['l_name'], 'customer.phone' => $customer['phone'],
        'customer.email' => $customer['email'], 'cart.items_count' => $customer['items_count'],
        'cart.total' => amountWithoutCode(amount: $customer['cart_total'], currencyCode: $customer['currency_code']),
    ];
@endphp
<li>
    <label class="k-left">
        <input type="checkbox" name="customer_ids[]" value="{{ $customer['customer_id'] }}" class="customer-checkbox form-check-input" data-k-says='@json($says, JSON_HEX_APOS)'>
        <x-k.avatar :name="$customer['name']" />
        <span class="k-left__who"><b><bdi>{{ $name }}</bdi></b><small dir="ltr">{{ $customer['phone'] }}</small>@unless ($customer['agreed'])<em>{{ translate('has_not_agreed_to_marketing_on_whatsapp') }}</em>@endunless</span>
        <span class="k-left__what"><b class="k-num">{{ amountWithCode(amount: $customer['cart_total'], currencyCode: $customer['currency_code']) }}</b><small>{{ countOf(of: 'piece', count: $customer['items_count']) }}</small></span>
        <time datetime="{{ $customer['last_activity'] }}" title="{{ dateForItsReaders(date: $customer['last_activity'], format: 'j M Y, H:i') }}">{{ Carbon\Carbon::parse($customer['last_activity'])->locale(getLanguageCode(country_code: getDefaultLanguage()))->diffForHumans() }}</time>
    </label>
</li>
