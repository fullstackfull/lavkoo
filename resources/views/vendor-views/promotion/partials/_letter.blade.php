{{-- An offer that waits for the shop: what customers get, what the shop is asked for, until when, and what that costs on one sale. Pass $offer. --}}
@use('App\Models\DiscountAgreement')
@use('App\Services\Commerce\RuleWords')
@use('App\Services\DiscountShares\AgreementWords')
@use('App\Services\DiscountShares\DiscountTerms')
@use('App\Services\DiscountShares\LetterToAShop')
@use('App\Services\DiscountShares\PlatformOffer')
@php
    $terms = $offer->terms;
    $given = AgreementWords::ofTheDiscount(terms: $terms, coupon: $offer->coupon);
    $costs = LetterToAShop::costsOf(terms: $terms, coupon: $offer->coupon);
@endphp
<article class="k-letter">
    <div class="k-letter__sheet">
        <header>
            <p>{{ translate('a_letter_from_the_platform') }}</p>
            <h2><bdi>{{ AgreementWords::ofTheOffer(offer: $terms) }}</bdi></h2>
        </header>
        <span @class(['k-stamp', 'is-wordy' => $costs['of'] !== LetterToAShop::PIECE]) aria-hidden="true"><b>{{ str_replace("\u{A0}", ' ', $given['off']) }}</b></span>
        <dl>
            <div>
                <dt>{{ translate('what_customers_get') }}</dt>
                <dd><strong>{{ $given['off'] }}</strong>
                    @if ($terms->source === DiscountTerms::SET){{ RuleWords::within(translate('off_a_set_with_your_products')) }}@elseif ($costs['of'] !== LetterToAShop::DELIVERY){{ RuleWords::within(translate('off_with_a_coupon')) }}@endif
                    @if ($terms->reference !== null)<code dir="ltr">{{ $terms->reference }}</code>@endif
                    @foreach ($given['rows'] as [$label, $value])
                        @continue(in_array($label, [translate('from'), translate('until')], true))
                        <small>{{ $label }}: <span class="k-num">{{ $value }}</span></small>
                    @endforeach
                    @if ($offer->products !== [])
                        <small>{{ translate('your_products_in_the_set') }}: <bdi>{{ collect($offer->products)->pluck('name')->implode(isReadFromTheRight() ? '، ' : ', ') }}</bdi></small>
                    @endif
                </dd>
            </div>
            <div>
                <dt>{{ translate('what_your_shop_is_asked_to_pay') }}</dt>
                <dd><strong class="k-num">{{ percentInFigures(figure: $terms->shopPercent + 0) }}</strong> {{ RuleWords::within(translate($costs['of'] === LetterToAShop::DELIVERY ? 'of_the_delivery_fee' : 'of_the_discount')) }}
                    @if ($costs['most'] !== null)<small>{{ translate('the_most_it_costs_you_in_one_order') }}: <span class="k-num">{{ $costs['most'] }}</span></small>@endif
                </dd>
            </div>
            @if ($terms->details['starts'] || $terms->details['ends'])
                <div>
                    <dt>{{ translate('its_days') }}</dt>
                    <dd>
                        @if ($terms->details['starts']){{ translate('from') }} <strong>{{ dateForItsReaders(date: $terms->details['starts'], format: 'j F Y') }}</strong>@endif
                        @if ($terms->details['ends']){{ $terms->details['starts'] ? RuleWords::within(translate('until')) : translate('until') }} <strong>{{ dateForItsReaders(date: $terms->details['ends'], format: 'j F Y') }}</strong>@endif
                    </dd>
                </div>
            @endif
        </dl>
    </div>
    <div class="k-letter__slip">
        <h3>{{ translate(['a_piece' => 'on_a_piece_sold_for_100', 'an_amount' => 'who_pays_this_discount', 'a_delivery' => 'who_pays_the_delivery'][$costs['of']]) }}</h3>
        @include('vendor-views.promotion.partials._who-pays', ['parts' => $costs['parts']])
        <form action="{{ route('vendor.platform-offers.answer') }}" method="post">
            @csrf
            <input type="hidden" name="offer" value="{{ $offer->key() }}">
            @if (!$offer->theShopPaysNow())
                <button type="submit" class="k-btn k-btn--primary" name="decision" value="{{ DiscountAgreement::ACCEPTED }}">{{ translate('agree_to_pay_this_part') }}</button>
            @endif
            @if ($offer->state !== PlatformOffer::REFUSED)
                <button type="submit" class="k-btn k-btn--secondary" name="decision" value="{{ DiscountAgreement::REFUSED }}">{{ translate($offer->theShopPaysNow() ? 'stop_paying_for_it' : 'refuse_to_pay') }}</button>
            @endif
        </form>
        <p class="k-letter__waits">{{ translate('until_you_answer_the_platform_pays_all_of_it') }}</p>
    </div>
</article>
