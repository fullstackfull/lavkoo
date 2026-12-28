{{-- What a passer-by reads first: open or closed, how much it takes off, and the ribbon of its days. deals.js writes it anew while the rules under the window are changed. --}}
@php
    use App\Services\Deals\DealsByTheirDays;
    use App\Services\Deals\TheLastPieces;

    $days = TheLastPieces::daysOf(sale: $clearanceConfig);
    $hours = TheLastPieces::hoursOf(sale: $clearanceConfig);
    $isBare = !request()->filled('searchValue') && $stockClearanceProduct->total() === 0;
    $isPiecewise = $clearanceConfig?->discount_type === 'product_wise';
@endphp
<header class="k-front__head">
    <div class="k-board-sign">
        <b>{{ translate($isOpen ? 'the_window_is_open' : 'the_window_is_closed') }}</b>
        <form action="{{ route('vendor.clearance-sale.status-update') }}" data-from="clearance-sale"
              method="post" id="clearance-sale-status-form" data-id="clearance-sale-status-form">
            @csrf
            <label class="switcher" for="clearance-sale-status">
                <input type="checkbox" class="switcher_input toggle-switch-message" value="1"
                       {{  $clearanceConfig?->is_active == 1 ? 'checked':'' }}
                       id="clearance-sale-status" name="status" @disabled(!$clearanceConfig)
                       aria-label="{{ translate('Active_Offer') }}"
                       data-modal-id="toggle-status-modal"
                       data-toggle-id="clearance-sale-status"
                       data-on-title="{{ asked(translate('begin_the_clearance')) }}"
                       data-off-title="{{ asked(translate('stop_the_clearance')) }}"
                       data-on-message="<p>{{ translate('customers_buy_these_pieces_at_their_last_price_while_its_days_run') }}</p>"
                       data-off-message="<p>{{ translate('all_goods_go_back_to_their_usual_price_and_stay_in_the_window') }}</p>">
                <span class="switcher_control"></span>
            </label>
        </form>
        <p>{{ match ($state) {
            null => translate('say_its_days_and_its_discount_first_then_put_the_goods_in'),
            DealsByTheirDays::RUNNING => translate($isBare ? 'it_is_open_and_nothing_stands_in_it_yet' : 'customers_see_these_goods_at_their_last_price_now'),
            DealsByTheirDays::COMING => translate('it_opens_by_itself_on_its_first_day'),
            DealsByTheirDays::OVER => translate('its_days_are_over_give_it_new_ones'),
            TheLastPieces::ASLEEP => translate('it_opens_again_when_its_hours_come'),
            default => translate('nobody_sees_it_until_you_switch_it_on'),
        } }}</p>
    </div>

    <div class="k-front__offer">
        <p data-k-off-for="flat" @if ($isPiecewise) hidden @endif><b class="k-num" dir="ltr"><span data-k-off>{{ $clearanceConfig?->discount_amount ?? 0 }}</span>%</b> <span>{{ translate('off_every_piece') }}</span></p>
        <p data-k-off-for="product_wise" @if (!$isPiecewise) hidden @endif><strong>{{ translate('every_piece_has_its_own_discount') }}</strong></p>
        <p class="k-front__hours"><x-k.icon name="clock" :size="15" /><span data-k-hours-whole @if ($hours !== null) hidden @endif>{{ translate('the_whole_day') }}</span><span data-k-hours-some class="k-num" @if ($hours === null) hidden @endif>{{ $hours !== null ? dateForItsReaders($clearanceConfig->offer_active_range_start, 'g:i A') . ' – ' . dateForItsReaders($clearanceConfig->offer_active_range_end, 'g:i A') : '' }}</span></p>
    </div>

    <figure @class(['k-ribbon', 'is-bare' => !$days]) data-k-ribbon style="--k-gone: {{ $days ? round($days['passed'] / $days['long'] * 100, 2) : 0 }}">
        <figcaption>
            <span>{{ translate('the_days_of_the_clearance') }}</span>
            @if ($days)
                <b data-k-ribbon-left>@if ($state === DealsByTheirDays::OVER){{ translate('its_days_are_over') }}@elseif ($state === DealsByTheirDays::RESTING){{ countOf(of: 'day', count: $days['long']) }}@elseif ($days['toCome'] > 0){{ translate('it_begins_in') }}: {{ countOf(of: 'day', count: $days['toCome']) }}@else{{ translate('its_days_still_left') }}: {{ countOf(of: 'day', count: $days['left']) }}@endif</b>
            @endif
        </figcaption>
        <div class="k-ribbon__cloth" aria-hidden="true"><i data-k-ribbon-today @if (!$days || $days['passed'] === 0 || $days['left'] === 0) hidden @endif><span>{{ translate('today') }}</span></i></div>
        <div class="k-ribbon__ends">
            <span>{{ translate('from') }} <b data-k-day-from>{{ $clearanceConfig?->duration_start_date ? dateForItsReaders($clearanceConfig->duration_start_date, 'j F Y') : '–' }}</b></span>
            <span>{{ translate('until') }} <b data-k-day-until>{{ $clearanceConfig?->duration_end_date ? dateForItsReaders($clearanceConfig->duration_end_date, 'j F Y') : '–' }}</b></span>
        </div>
    </figure>
</header>
