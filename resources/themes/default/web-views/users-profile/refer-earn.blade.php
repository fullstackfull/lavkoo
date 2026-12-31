@extends('layouts.front-end.app')

@section('title', translate('invite_a_friend_and_earn'))

@section('content')
    @php
        $shopName = getWebConfig(name: 'company_name');
        $code = $customer_detail->referral_code;
        $friendsPart = $forTheFriend ? ($forTheFriend['isShare'] ? percentInFigures(figure: $forTheFriend['figure']) : webCurrencyConverter(amount: $forTheFriend['figure'])) : null;
        // Tagged, so a referral that works can be seen working. Untagged, every visit a customer's own link brought in was recorded as (direct) and the referral
        // programme looked like it produced nothing at all.
        $link = app(\App\Services\Analytics\Support\ShareLink::class)->forReferral(route('home') . '?referral_code=' . $code);
        $message = strtr(translate($friendsPart ? 'come_to_the_shop_with_my_code_and_get_this_much_off' : 'come_to_the_shop_with_my_code'), [':shop' => $shopName, ':code' => $code, ':part' => $friendsPart]);
    @endphp
    <x-lk.room :title="translate('invite_a_friend_and_earn')">
        <section class="lk-invite" data-lk-scheme="dark">
            <div class="lk-invite__two" aria-hidden="true">
                <span class="lk-invite__niche">{{ mb_strtoupper(mb_substr(trim((string) $customer_detail->f_name), 0, 1)) }}</span>
                <x-lk.scene name="rings_link" :height="96" />
                <span class="lk-invite__niche is-open"><x-lk.icon name="user" /></span>
            </div>
            <h2>{{ $forMe && $friendsPart ? translate('one_shop_for_two_and_a_gift_for_each') : translate('bring_a_friend_to_the_shop') }}</h2>
            <p>
                @if ($friendsPart){{ strtr(translate('your_friend_gets_this_much_off_the_first_order'), [':part' => $friendsPart]) }}@endif
                @if ($forMe){{ strtr(translate('and_this_much_comes_into_your_wallet'), [':amount' => webCurrencyConverter(amount: $forMe)]) }}@endif
                @if (!$friendsPart && !$forMe){{ translate('send_your_code_to_someone_who_would_like_it_here') }}@endif
            </p>
            <x-lk.ticket>
                <small>{{ translate('your_personal_code') }}</small>
                <b class="lk-invite__code"><bdi>{{ $code }}</bdi></b>
                <x-slot:stub><x-lk.button kind="quiet" small icon="copy" class="click-to-copy-data-value" :data-value="$code"><span data-lk-word aria-live="polite">{{ translate('copy') }}</span></x-lk.button></x-slot:stub>
            </x-lk.ticket>
            <div class="lk-invite__do">
                <x-lk.button kind="main" icon="send" directional data-toggle="modal" data-target="#social-share-modal">{{ translate('share_the_code') }}</x-lk.button>
                <x-lk.button kind="text" :href="'https://api.whatsapp.com/send?text=' . rawurlencode($message . ' ' . $link)" target="_blank" rel="noopener">{{ translate('WhatsApp') }}</x-lk.button>
                <x-lk.button kind="text" :href="'mailto:?subject=' . rawurlencode($shopName) . '&body=' . rawurlencode($message . ' ' . $link)">{{ translate('email') }}</x-lk.button>
            </div>
        </section>

        <h2 class="lk-invite__how">{{ translate('how_an_invitation_goes') }}</h2>
        <ol class="lk-steps3">
            <li><x-lk.scene name="card" :height="84" /><h3>{{ translate('you_send_the_code') }}</h3><p>{{ translate('to_a_friend_who_has_no_account_here_yet') }}</p></li>
            <li><x-lk.scene name="door" :height="84" /><h3>{{ translate('your_friend_opens_an_account') }}</h3><p>{{ $friendsPart ? strtr(translate('writes_the_code_there_and_the_first_order_costs_this_much_less'), [':part' => $friendsPart]) : translate('and_writes_the_code_there') }}</p></li>
            @if ($forMe)
                <li><x-lk.scene name="gift" :height="84" /><h3>{{ translate('the_first_order_arrives') }}</h3><p>{{ strtr(translate('and_this_much_comes_into_your_wallet'), [':amount' => webCurrencyConverter(amount: $forMe)]) }}</p></li>
            @endif
        </ol>
    </x-lk.room>
    @include('layouts.front-end.partials.modal._social-share-modal', ['link' => $link])
@endsection
