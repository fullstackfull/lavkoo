{{-- When the shop is busy, which is when to send a message and when somebody has to be there: every hour of the week as an arch, the darker the more visits it had. --}}
@php
    use App\Services\Analytics\Reporting\WhenTheShopIsBusy;
    use App\Services\Analytics\Reporting\WordsOfTheVisits;

    $busy = $data['busy'];
    $told = collect(['visits' => translate('visits'), 'orders' => translate('orders')])->map(static fn (string $name, string $of): array => ['name' => $name, 'highest' => $busy ? WhenTheShopIsBusy::highest($busy[$of]) : null]);
@endphp
<section class="k-pane k-week" @if ($busy) data-k-week="{{ json_encode($busy) }}" data-k-days="{{ json_encode(WordsOfTheVisits::days()) }}" @endif aria-label="{{ translate('by_hour_of_day') }}">
    @if (!$told['visits']['highest'])
        @include('admin-views.analytics.sections._empty', ['state' => ($data['hours']['state'] ?? 'ok') === 'ok' ? 'no_traffic' : $data['hours']['state']])
    @else
        <header class="k-week__head">
            @foreach ($told as $of => $one)
                <p data-k-week-said="{{ $of }}" @if (!$loop->first) hidden @endif>
                    @if ($one['highest'])
                        <span>{{ $of === 'visits' ? translate('most_visits_come_on') : translate('most_orders_come_on') }}</span>
                        <strong>{{ WordsOfTheVisits::ofDay($one['highest']['day']) }} <b class="k-num">{{ WordsOfTheVisits::ofHour($one['highest']['hour']) }}</b></strong>
                    @else<span>{{ translate('no_visit_bought_anything_in_this_period') }}</span>@endif
                </p>
            @endforeach
            <div class="k-segments" data-k-segments role="group" aria-label="{{ translate('told_by') }}">
                @foreach ($told as $of => $one)<button type="button" data-k-week-of="{{ $of }}" data-k-name="{{ $one['name'] }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" @disabled(!$one['highest'])>{{ $one['name'] }}</button>@endforeach
            </div>
        </header>
        <div data-k-week-field></div>
    @endif
</section>
@includeWhen($told['visits']['highest'], 'admin-views.analytics.sections._breakdown', ['breakdown' => $data['weekdays'], 'title' => translate('by_day_of_week'), 'label' => translate('weekday'), 'dimension' => 'weekday', 'showEngagement' => false, 'showRevenue' => false])
