{{-- What a shop asked to be paid, written as a cheque: from whom, to whom, how much, on which account. Expects `request` and `sum` (written); `large` on its own page. --}}
@php
    $large ??= false;
    $account = $request['withdrawal_method_fields'];
    $account = is_string($account) ? (array) json_decode($account, true) : (array) $account;
    $owner = $request->seller ? trim($request->seller->f_name . ' ' . $request->seller->l_name) : '';
@endphp
<article @class(['k-cheque', 'is-large' => $large, 'is-paid' => $request->approved == 1, 'is-refused' => $request->approved == 2])>
    <header class="k-cheque__head">
        <p><span class="visually-hidden">{{ translate('from_whom') }}: </span><bdi>{{ getInHouseShopConfig(key: 'name') }}</bdi></p>
        <p class="k-cheque__no"><span>{{ translate('request_number') }}</span> <b class="k-num">{{ $request['id'] }}</b></p>
    </header>
    <p class="k-cheque__to"><span>{{ translate('pay_to') }}</span> <b dir="auto">{{ $request->seller?->shop?->name ?? ($owner ?: translate('the_seller_is_no_longer_here')) }}</b></p>
    <p class="k-cheque__on"><span>{{ translate('on_the_account') }}</span> <bdi>{{ $account['method_name'] ?? ($request->seller?->bank_name ?: translate('no_data_found')) }}</bdi></p>
    <p class="k-cheque__sum" style="--k-letters:{{ mb_strlen($sum) }}"><span class="visually-hidden">{{ translate('amount') }}: </span><span class="k-num">{{ $sum }}</span></p>
    <p class="k-cheque__date"><span @class(['visually-hidden' => !$large])>{{ translate('asked_on') }}</span> @if ($request->created_at)<time datetime="{{ $request->created_at->toIso8601String() }}">{{ dateForItsReaders($request->created_at, 'j M Y') }}</time>@endif</p>
    <p class="k-cheque__sign">@if ($request->approved == 1)<span class="k-cheque__stamp">{{ translate('approved') }}</span>@elseif ($request->approved == 2)<span class="k-cheque__stamp">{{ translate('denied') }}</span>@else<span dir="auto">{{ $owner }}</span>@endif</p>
</article>
