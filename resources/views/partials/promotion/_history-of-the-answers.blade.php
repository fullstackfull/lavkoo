{{-- Every answer a shop gave to who pays for a discount of the platform's: only added to, never changed. --}}
@use('App\Services\DiscountShares\DiscountTerms')
@if ($history->total() > 0)
    <div class="k-card">
        <div class="k-card__body"><h3 class="k-card__title">{{ translate('history') }}</h3></div>
        <div class="k-table-wrap">
            <table class="k-table">
                <thead>
                <tr>
                    <th>{{ translate('date') }}</th>
                    @if ($showsTheShop)
                        <th>{{ translate('shop') }}</th>
                    @endif
                    <th>{{ translate('offers') }}</th>
                    <th>{{ translate('what_the_shop_is_asked_to_pay') }}</th>
                    <th>{{ translate('decision') }}</th>
                    <th>{{ translate('decided_by') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($history as $decision)
                    <tr>
                        <td><span class="k-num">{{ $decision->created_at?->format('Y-m-d H:i') }}</span></td>
                        @if ($showsTheShop)
                            <td>{{ $decision->seller?->shop?->name }}</td>
                        @endif
                        <td>
                            @if ($decision->source === DiscountTerms::STANDING)
                                {{ translate('agree_beforehand') }}
                            @else
                                {{ $decision->terms['title'] ?? translate($decision->source === DiscountTerms::SET ? 'bundle_buy_the_set' : 'coupon') }}
                                <span class="k-text-subtle k-num" dir="ltr">{{ $decision->reference }}</span>
                            @endif
                        </td>
                        <td><span class="k-num">{{ $decision->shop_percent }}%</span> {{ translate('of_the_discount') }}</td>
                        <td>{{ translate('offer_' . ['accepted' => 'agreed', 'refused' => 'refused', 'ended' => 'ended'][$decision->decision]) }}</td>
                        <td>{{ $decision->decided_by_name }} <span class="k-text-subtle">({{ translate($decision->decided_by_type === 'seller' ? 'owner' : 'staff') }} · {{ translate('through_' . $decision->decided_through) }})</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="k-pager">{{ $history->links() }}</div>
    </div>
@endif
