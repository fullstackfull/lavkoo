{{-- A discount of the platform's and the shops it asks to share it: who pays now, drawn as rings. Pass $offer, $onStage. --}}
@use('App\Services\Commerce\RuleWords')
@use('App\Services\DiscountShares\AgreementWords')
@use('App\Services\DiscountShares\PlatformOffer')
@php
    $terms = $offer['terms'];
    $given = AgreementWords::ofTheDiscount(terms: $terms, coupon: $offer['coupon']);
@endphp
<article class="k-pane k-pact {{ $onStage ? 'k-night k-stage' : '' }}">
    <div class="k-pact__what">
        <x-k.ticket :off="$given['off']" :name="AgreementWords::ofTheOffer(offer: $terms)" :code="$terms->reference" :rows="$given['rows']" />
        <p class="k-pact__asks">
            {{ translate('the_shop_is_asked_to_pay') }} <b class="k-num">{{ percentInFigures(figure: $terms->shopPercent + 0) }}</b> {{ RuleWords::within(translate('of_the_discount')) }}
            @if ($terms->theShopsPartOfAHundred() !== null)
                <small><span class="k-num">{{ $terms->theShopsPartOfAHundred() + 0 }}</span> {{ RuleWords::within(translate('of_every_100_sold')) }}</small>
            @endif
        </p>
    </div>
    <ul class="k-pact__shops">
        @foreach ($offer['shops'] as $shop)
            <li class="is-{{ $shop['offer']->state }}">
                @include('admin-views.coupon.partials._rings', ['shop' => $terms->shopPercent, 'linked' => $shop['offer']->theShopPaysNow()])
                <div>
                    <h3><bdi>{{ $shop['seller']->shop?->name ?? $shop['seller']->f_name }}</bdi></h3>
                    <p>{{ AgreementWords::ofTheState(state: $shop['offer']->state) }}</p>
                    @if ($shop['offer']->decision !== null)
                        <small>{{ AgreementWords::ofTheHand(decision: $shop['offer']->decision) }}{{ isReadFromTheRight() ? '،' : ',' }} {{ dateForItsReaders(date: $shop['offer']->decision->created_at, format: 'j M Y, H:i') }}</small>
                    @endif
                </div>
            </li>
        @endforeach
        @if ($offer['to_all_shops'])
            <li class="is-waiting">
                @include('admin-views.coupon.partials._rings', ['shop' => $terms->shopPercent, 'linked' => false])
                <div>
                    <h3>{{ $offer['shops']->isEmpty() ? translate('every_shop') : translate('every_other_shop') }}</h3>
                    <p>{{ translate('it_has_not_answered_until_then_the_platform_pays_the_whole_discount') }}</p>
                </div>
            </li>
        @endif
    </ul>
</article>
