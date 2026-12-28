{{-- What a featured deal asks for. Pass $deal, null for a new one. --}}
<input type="text" name="deal_type" value="feature_deal" hidden>
@include('admin-views.deal.partials._name-in-every-language', ['example' => translate('Top_Featured_Deals')])
@include('admin-views.deal.partials._from-day-to-day')
@include('admin-views.deal.partials._in-which-markets', ['lead' => translate('one_featured_deal_stands_in_each_market_at_a_time')])
@include('admin-views.deal.partials._search-and-sharing')
