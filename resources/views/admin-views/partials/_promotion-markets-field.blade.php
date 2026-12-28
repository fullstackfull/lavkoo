{{-- Which markets a promotion runs in, for the form that adds or edits it: a campaign, a banner or a deal. Nothing while storefronts are off.
     Pass $promotionMarkets (the App\Services\Storefront\PromotionMarkets of its kind), $promotion (the stored row, null for a new one) and
     $fieldId; $label and $boxClass where the form has a sentence or a spacing of its own. --}}
@if (count($promotionMarkets->choices()) > 0)
    @php($__runsIn = $promotion ? $promotionMarkets->of($promotion) : [])
    <div class="{{ $boxClass ?? 'form-group mb-0 mt-3' }}">
        <label class="form-label" for="{{ $fieldId }}">{{ $label ?? translate('markets') }}</label>
        {{-- A list with nothing chosen posts nothing, which reads like a form that never asked: this empty value says that it did. --}}
        <input type="hidden" name="{{ $promotionMarkets::FIELD }}[]" value="">
        <select name="{{ $promotionMarkets::FIELD }}[]" id="{{ $fieldId }}" class="form-control" multiple size="{{ min(count($promotionMarkets->choices()), 6) }}">
            @foreach ($promotionMarkets->choices() as $market)
                <option value="{{ $market }}" data-k-picture="{{ \App\Services\Storefront\StorefrontChoice::flagOf(country: $market) }}" @selected(in_array($market, $__runsIn, true))>{{ \App\Services\Storefront\StorefrontChoice::nameOf($market) }}</option>
            @endforeach
        </select>
        <p class="text-muted small mb-0 mt-1">
            {{ $promotionMarkets->mayChooseEveryMarket() ? translate('choose_none_to_run_in_every_market') : translate('choose_none_to_run_in_every_market_you_work_with') }}
        </p>
    </div>
@endif
