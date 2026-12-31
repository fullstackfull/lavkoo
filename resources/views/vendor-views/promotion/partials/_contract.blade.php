{{-- What the shop agrees to beforehand, as a contract of three clauses: signed and in force, or open to be signed. --}}
@use('App\Services\Commerce\RuleWords')
@use('App\Services\DiscountShares\AgreementWords')
@php
    // Before anything is written the example shows half of a discount of 20%.
    $figure = static fn (string $clause, int $else): float => is_numeric($written = old($clause, $standing?->terms[$clause] ?? $else)) && $written > 0 && $written <= 100 ? (float) $written : $else;
    $off = $figure('discount_percent_up_to', 20);
    $share = round($off * $figure('shop_percent_up_to', 50) / 100, 2);
@endphp
<section @class(['k-contract', 'is-signed' => $standing !== null]) @if ($isTheOwner) data-k-contract @endif>
    <div class="k-contract__about">
        <h2>{{ translate('agree_beforehand') }}</h2>
        <p>{{ translate('for_percentage_discounts_within_these_bounds_you_are_not_asked_each_time_an_answer_to_one_offer_goes_before_this') }}</p>
        @if ($standing !== null)
            <div class="k-contract__force">
                <i class="k-contract__seal" aria-hidden="true"><x-k.icon name="check" :size="20" /></i>
                <div>
                    <strong>{{ translate('in_force_until') }} {{ dateForItsReaders(date: $standing->terms['until'], format: 'j F Y') }}</strong>
                    <p>{{ translate('the_most_your_shop_pays_of_a_discount') }}: <b class="k-num">{{ percentInFigures(figure: $standing->terms['shop_percent_up_to'] + 0) }}</b></p>
                    <p>{{ translate('the_largest_discount') }}: <b class="k-num">{{ percentInFigures(figure: $standing->terms['discount_percent_up_to'] + 0) }}</b></p>
                    <small>{{ AgreementWords::ofTheHand(decision: $standing) }}{{ isReadFromTheRight() ? '،' : ',' }} {{ dateForItsReaders(date: $standing->created_at, format: 'j M Y, g:i A') }}</small>
                    @if ($isTheOwner)
                        <form action="{{ route('vendor.platform-offers.end-the-agreement') }}" method="post">
                            @csrf
                            @method('delete')
                            <button type="submit" class="k-btn k-btn--secondary k-btn--sm">{{ translate('end_this_agreement') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        @endif
        @if ($isTheOwner)
            <div class="k-contract__example">
                <p>{{ translate('on_a_piece_sold_for_100_with_a_discount_of') }} <b class="k-num" data-k-contract-off>{{ $off }}%</b>{{ isReadFromTheRight() ? '،' : ',' }} {{ RuleWords::within(translate('your_shop_pays_at_most')) }} <b class="k-num" data-k-contract-share>{{ $share }}</b></p>
                @include('vendor-views.promotion.partials._who-pays', ['parts' => [
                    ['who' => 'the_customer', 'weight' => 100 - $off, 'written' => 100 - $off],
                    ['who' => 'the_platform', 'weight' => round($off - $share, 2), 'written' => round($off - $share, 2)],
                    ['who' => 'your_shop', 'weight' => $share, 'written' => $share],
                ]])
            </div>
        @else
            <p class="k-contract__closed"><x-k.icon name="lock" :size="16" />{{ translate('only_the_account_holder_can_do_this') }}</p>
        @endif
    </div>
    @if ($isTheOwner)
        <form action="{{ route('vendor.platform-offers.agree-beforehand') }}" method="post" class="k-contract__paper" data-k-contract-paper>
            @csrf
            <h3>{{ translate($standing === null ? 'the_terms_of_your_agreement' : 'write_new_terms') }}</h3>
            <ol>
                <li>
                    <x-k.field :label="translate('the_most_your_shop_pays_of_a_discount')" for="shop-percent-up-to" :error="$errors->first('shop_percent_up_to')">
                        <span class="k-contract__share"><input type="number" class="form-control" id="shop-percent-up-to" name="shop_percent_up_to" min="1" max="100" step="0.01" required value="{{ old('shop_percent_up_to', $standing?->terms['shop_percent_up_to']) }}"><b>%</b></span>
                    </x-k.field>
                </li>
                <li>
                    <x-k.field :label="translate('the_largest_discount')" for="discount-percent-up-to" :error="$errors->first('discount_percent_up_to')">
                        <span class="k-contract__share"><input type="number" class="form-control" id="discount-percent-up-to" name="discount_percent_up_to" min="1" max="100" step="0.01" required value="{{ old('discount_percent_up_to', $standing?->terms['discount_percent_up_to']) }}"><b>%</b></span>
                    </x-k.field>
                </li>
                <li>
                    <x-k.field :label="translate('until')" for="agreed-until" :error="$errors->first('until')">
                        <input type="date" class="form-control" id="agreed-until" name="until" min="{{ today()->toDateString() }}" max="{{ today()->addYear()->toDateString() }}" required value="{{ old('until', $standing?->terms['until']) }}">
                    </x-k.field>
                </li>
            </ol>
            <div class="k-contract__sign">
                <label>
                    <input type="checkbox" class="k-tick" name="agree" value="1" required>
                    <span>{{ translate('i_agree_that_my_shop_pays_its_part_of_the_platforms_discounts_within_these_bounds') }}</span>
                </label>
                @if ($errors->has('agree'))<p class="k-field__error" role="alert">{{ $errors->first('agree') }}</p>@endif
                <button type="submit" class="k-btn k-btn--primary">{{ translate('sign_the_agreement') }}</button>
            </div>
        </form>
    @endif
</section>
