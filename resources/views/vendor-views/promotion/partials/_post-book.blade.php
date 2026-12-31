{{-- The post book: every answer the shop gave, the newest first. It is only added to, never changed. --}}
@use('App\Services\Commerce\RuleWords')
@use('App\Services\DiscountShares\AgreementWords')
@use('App\Services\DiscountShares\DiscountTerms')
<section class="k-post-book">
    <h2>{{ translate('what_your_shop_answered') }}</h2>
    <ol>
        @foreach ($history as $decision)
            <li class="is-{{ $decision->decision }}">
                <time datetime="{{ $decision->created_at?->toIso8601String() }}"><b>{{ dateForItsReaders(date: $decision->created_at, format: 'j M Y') }}</b> <span class="k-num">{{ dateForItsReaders(date: $decision->created_at, format: 'g:i A') }}</span></time>
                <i aria-hidden="true"><x-k.icon :name="$decision->decision === 'accepted' ? 'check' : 'close'" :size="14" /></i>
                <div>
                    <p><strong>{{ translate('offer_' . ['accepted' => 'agreed', 'refused' => 'refused', 'ended' => 'ended'][$decision->decision]) }}:</strong>
                        @if ($decision->source === DiscountTerms::STANDING)
                            {{ translate('agree_beforehand') }}
                        @else
                            <bdi>{{ AgreementWords::ofTheOffer(offer: $decision) }}</bdi>
                            @if ($decision->reference)<code dir="ltr">{{ $decision->reference }}</code>@endif
                        @endif
                    </p>
                    <small>{{ AgreementWords::ofTheHand(decision: $decision) }}</small>
                </div>
                <span class="k-post-book__share"><b class="k-num">{{ percentInFigures(figure: $decision->shop_percent + 0) }}</b> {{ RuleWords::within(translate(($decision->terms['details']['coupon_type'] ?? null) === 'free_delivery' ? 'of_the_delivery_fee' : 'of_the_discount')) }}</span>
            </li>
        @endforeach
    </ol>
    <div class="k-pager">{{ $history->links() }}</div>
</section>
