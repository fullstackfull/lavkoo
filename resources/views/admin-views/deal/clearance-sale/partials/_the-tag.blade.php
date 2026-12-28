{{-- The tag that hangs on the last pieces: until when, how much, in which hours. It stays beside the products and beside the rules, and follows the rules while they are written. --}}
@php
    use App\Services\Deals\TheLastPieces;

    $offEveryPiece = $clearanceConfig?->discount_amount ?? 0;
    $hours = TheLastPieces::hoursOf(sale: $clearanceConfig);
@endphp
<aside class="k-tag" aria-label="{{ translate('what_the_tag_says') }}">
    <div class="k-tag__top">
        @if ($clearanceConfig)
            @include('admin-views.deal.partials._state', ['state' => TheLastPieces::stateOf(sale: $clearanceConfig)])
        @else
            <x-k.badge>{{ translate('not_set_up_yet') }}</x-k.badge>
        @endif
        <form action="{{ route('admin.deal.clearance-sale.status-update') }}" data-from="clearance-sale"
              method="post" id="clearance-sale-status-form" class="no-reload-form">
            @csrf
            <label class="switcher" for="clearance-sale-status">
                <input
                    class="switcher_input custom-modal-plugin"
                    type="checkbox" value="1" name="status"
                    id="clearance-sale-status"
                    {{  $clearanceConfig?->is_active == 1 ? 'checked':'' }}
                    @disabled(!$mayChangeTheSale)
                    aria-label="{{ translate('Active_Offer') }}"
                    data-modal-type="input-change-form"
                    data-modal-form="#clearance-sale-status-form"
                    data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/clearance-sale-on.png') }}"
                    data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/clearance-sale-off.png') }}"
                    data-on-title="{{ translate('Are_you_sure_to_turn_on_the_Clearance_Sale').'?'}}"
                    data-off-title="{{ translate('Are_you_sure_to_turn_off_the_Clearance_Sale').'?'}}"
                    data-on-message="<p>{{ translate('when_you_turn_on_the_clearance_sale_customers_can_get_the_clearance_offer_of_your_products_when_they_want_to_purchase_from_your_store')}}</p>"
                    data-off-message="<p>{{ translate('if_you_turn_off_the_clearance_sale_customers_will_not_get_the_clearance_offer_of_your_products_when_they_want_to_purchase_from_your_store.')}}</p>"
                    data-on-button-text="{{ translate('turn_on') }}"
                    data-off-button-text="{{ translate('turn_off') }}">
                <span class="switcher_control"></span>
            </label>
        </form>
    </div>

    <p class="k-tag__word"><span>{{ translate('while_they_last') }}</span></p>
    <p class="k-tag__off" data-k-off-for="flat" @if ($clearanceConfig?->discount_type === 'product_wise') hidden @endif><b class="k-num" dir="ltr"><span data-k-off>{{ $offEveryPiece }}</span>%</b>{{ translate('off_every_piece') }}</p>
    <p class="k-tag__off" data-k-off-for="product_wise" @if ($clearanceConfig?->discount_type !== 'product_wise') hidden @endif>{{ translate('every_piece_has_its_own_discount') }}</p>

    <dl class="k-tag__days">
        <div><dt>{{ translate('from') }}</dt><dd data-k-day-from>{{ $clearanceConfig?->duration_start_date ? dateForItsReaders($clearanceConfig->duration_start_date, 'j F Y') : '–' }}</dd></div>
        <div><dt>{{ translate('until') }}</dt><dd data-k-day-until>{{ $clearanceConfig?->duration_end_date ? dateForItsReaders($clearanceConfig->duration_end_date, 'j F Y') : '–' }}</dd></div>
    </dl>

    <figure @class(['k-dial', 'is-whole' => $hours === null]) data-k-dial style="--k-from:{{ $hours['from'] ?? 0 }};--k-long:{{ $hours['long'] ?? 100 }};--k-now:{{ TheLastPieces::shareOfTheDay(moment: now()) }}">
        <svg viewBox="0 0 120 120" aria-hidden="true">
            <defs><pattern id="k-hatch" width="5" height="5" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="2.6" height="5" /></pattern></defs>
            <circle class="k-dial__day" cx="60" cy="60" r="44" pathLength="100" />
            <circle class="k-dial__awake" cx="60" cy="60" r="44" pathLength="100" />
            <circle class="k-dial__hours" cx="60" cy="60" r="55" pathLength="96" />
            <g class="k-dial__hand"><path d="M60 60V22" /><circle cx="60" cy="60" r="3.4" /></g>
        </svg>
        <span class="k-dial__at" aria-hidden="true"><i>0</i><i>6</i><i>12</i><i>18</i></span>
        <figcaption>
            <span data-k-hours-whole @if ($hours !== null) hidden @endif>{{ translate('the_whole_day') }}</span>
            <span data-k-hours-some dir="ltr" class="k-num" @if ($hours === null) hidden @endif>{{ $hours !== null ? $clearanceConfig->offer_active_range_start->format('H:i') . ' – ' . $clearanceConfig->offer_active_range_end->format('H:i') : '' }}</span>
        </figcaption>
    </figure>
    <p class="k-tag__wrong" data-k-hours-wrong @if ($hours === null || $hours['long'] > 0) hidden @endif><x-k.icon name="alert" :size="16" />{{ translate('the_hours_end_before_they_begin_so_nobody_will_see_the_sale') }}</p>

    <p class="k-tag__home" data-k-at-home @if ($clearanceConfig && !$clearanceConfig->show_in_homepage) hidden @endif><x-k.icon name="home" :size="15" />{{ translate('it_also_stands_on_the_home_page') }}</p>

    <div class="k-tag__turn">
        <button type="button" class="k-btn k-btn--secondary k-btn--block" data-k-turn="rules"><x-k.icon name="sliders" :size="15" />{{ translate('change_the_rules') }}</button>
        <button type="button" class="k-btn k-btn--ghost k-btn--block" data-k-turn="pieces"><x-k.icon name="chevron-start" :size="15" />{{ translate('back_to_the_pieces') }}</button>
    </div>
</aside>
