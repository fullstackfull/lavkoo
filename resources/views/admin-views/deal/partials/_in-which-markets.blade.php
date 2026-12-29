{{-- The markets a deal runs in. Pass $promotionMarkets, $deal and $lead, what one of its kind does to the other in a market. --}}
@if (count($promotionMarkets->choices()) > 0)
    <x-k.part class="k-markets" data-k-markets :title="translate('in_which_markets')" :lead="$lead">
        <div class="k-part__fields">
            @include('admin-views.partials._promotion-markets-field', ['promotion' => $deal, 'fieldId' => 'deal-markets', 'boxClass' => 'k-field'])
        </div>
    </x-k.part>
@endif
