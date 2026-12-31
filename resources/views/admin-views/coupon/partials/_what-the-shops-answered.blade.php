{{-- Every answer a shop gave, the newest first: only added to, never changed. --}}
@use('App\Services\Commerce\RuleWords')
@use('App\Services\DiscountShares\AgreementWords')
@use('App\Services\DiscountShares\DiscountTerms')
<section class="k-pact__past">
    <h2>{{ translate('what_the_shops_answered') }}</h2>
    <x-k.story>
        @foreach ($history as $decision)
            <x-k.moment :name="$decision->seller?->shop?->name ?? translate('shop_not_found')" :when="dateForItsReaders(date: $decision->created_at, format: 'j M Y, H:i')" :icon="$decision->decision === 'accepted' ? 'check' : 'close'" :state="$decision->decision === 'refused' ? 'bad' : null">
                @if ($decision->source === DiscountTerms::STANDING)
                    @if ($decision->decision === 'ended')
                        {{ translate('it_ended_its_agreement_beforehand') }}
                    @else
                        {{ translate('it_agreed_beforehand_to_pay_up_to') }} <b class="k-num">{{ percentInFigures(figure: $decision->shop_percent + 0) }}</b> {{ RuleWords::within(translate('of_the_discount')) }}
                    @endif
                @else
                    @if ($decision->decision === 'accepted')
                        {{ translate('it_agreed_to_pay') }}
                    @elseif ($decision->decision === 'refused')
                        {{ translate('it_refused_to_pay') }}
                    @else
                        {{ translate('it_no_longer_pays') }}
                    @endif
                    <b class="k-num">{{ percentInFigures(figure: $decision->shop_percent + 0) }}</b> {{ RuleWords::within(translate('of_the_discount')) }}: <bdi>{{ AgreementWords::ofTheOffer(offer: $decision) }}</bdi>
                    @if ($decision->reference)<code dir="ltr">{{ $decision->reference }}</code>@endif
                @endif
                <small>{{ AgreementWords::ofTheHand(decision: $decision) }}</small>
            </x-k.moment>
        @endforeach
    </x-k.story>
    <div class="k-pager">{{ $history->links() }}</div>
</section>
