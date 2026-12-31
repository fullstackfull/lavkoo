{{-- An offer the shop has answered, closed under the seal of its answer, which it may change. Pass $offer. --}}
@use('App\Models\DiscountAgreement')
@use('App\Services\DiscountShares\AgreementWords')
@use('App\Services\DiscountShares\PlatformOffer')
@php
    $terms = $offer->terms;
    $given = AgreementWords::ofTheDiscount(terms: $terms, coupon: $offer->coupon);
@endphp
<li @class(['k-envelope', 'is-agreed' => $offer->theShopPaysNow()])>
    <span class="k-envelope__paper" aria-hidden="true"><i><x-k.icon :name="$offer->theShopPaysNow() ? 'check' : 'close'" :size="17" /></i></span>
    <div class="k-envelope__said">
        <h3><bdi>{{ AgreementWords::ofTheOffer(offer: $terms) }}</bdi></h3>
        <p><b class="k-num">{{ $given['off'] }}</b>@if ($terms->reference !== null) <code dir="ltr">{{ $terms->reference }}</code>@endif
            @if ($terms->details['ends'])<span>{{ translate('until') }} {{ dateForItsReaders(date: $terms->details['ends'], format: 'j M Y') }}</span>@endif</p>
        <p class="k-envelope__answer"><strong>{{ translate('offer_' . $offer->state) }}</strong>
            <span>{{ translate($offer->theShopPaysNow() ? 'your_shop_pays' : 'the_platform_pays_all_of_it') }}@if ($offer->theShopPaysNow()) <b class="k-num">{{ percentInFigures(figure: $terms->shopPercent + 0) }}</b>@endif</span></p>
        @if ($offer->decision !== null)
            <small>{{ AgreementWords::ofTheHand(decision: $offer->decision) }}{{ isReadFromTheRight() ? '،' : ',' }} {{ dateForItsReaders(date: $offer->decision->created_at, format: 'j M Y, g:i A') }}</small>
        @endif
        <form action="{{ route('vendor.platform-offers.answer') }}" method="post">
            @csrf
            <input type="hidden" name="offer" value="{{ $offer->key() }}">
            @if (!$offer->theShopPaysNow())
                <button type="submit" class="k-btn k-btn--secondary k-btn--sm" name="decision" value="{{ DiscountAgreement::ACCEPTED }}">{{ translate('agree_to_pay_this_part') }}</button>
            @endif
            @if ($offer->state !== PlatformOffer::REFUSED)
                <button type="submit" class="k-btn k-btn--secondary k-btn--sm" name="decision" value="{{ DiscountAgreement::REFUSED }}">{{ translate('stop_paying_for_it') }}</button>
            @endif
        </form>
    </div>
</li>
