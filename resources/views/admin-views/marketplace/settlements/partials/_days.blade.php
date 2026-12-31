{{-- On which days the settlements of this shop are drawn. Without days of its own it follows those of the platform. --}}
<section class="k-pane k-sheet k-with-it" id="settlement-days">
    <h2 class="k-title">{{ translate('days_of_the_settlements') }}</h2>
    <p class="k-note">
        {{ translate('a_settlement_is_drawn_on_these_days_and_waits_for_your_approval') }}
        @if ($days['next'])<b>{{ translate('next_one') }}: <time>{{ dateForItsReaders($days['next'], 'l, j M Y') }}</time></b>@endif
    </p>
    <form action="{{ route('admin.marketplace.settlements.days', $sellerId) }}" method="post">
        @csrf
        <div class="k-fields">
        <x-k.field :label="translate('how_often_settlements_are_drawn')" for="rhythm" :error="$errors->first('rhythm')">
            <select class="form-control" id="rhythm" name="rhythm">
                <option value="">{{ translate('as_the_platform_does') }} ({{ translate($days['platform']->rhythm) }})</option>
                @foreach (\App\Services\Marketplace\SettlementDays::RHYTHMS as $rhythm)
                    <option value="{{ $rhythm }}" @selected(old('rhythm', $days['own']?->rhythm) === $rhythm)>{{ translate($rhythm) }}</option>
                @endforeach
            </select>
        </x-k.field>
        <x-k.field :label="translate('day_of_the_week_for_weekly_settlements')" for="weekday" :error="$errors->first('weekday')">
            <select class="form-control" id="weekday" name="weekday">
                @foreach (\App\Services\Marketplace\CalendarOfSettlements::WEEKDAYS as $place => $weekday)
                    <option value="{{ $place + 1 }}" @selected((int) old('weekday', $days['own']?->weekday ?? $days['platform']->weekday) === $place + 1)>{{ translate($weekday) }}</option>
                @endforeach
            </select>
        </x-k.field>
        <x-k.field :label="translate('day_of_the_month_for_monthly_settlements')" for="day_of_month" :error="$errors->first('day_of_month')">
            <input type="number" class="form-control" id="day_of_month" name="day_of_month" min="1" max="{{ \App\Services\Marketplace\SettlementDays::LAST_DAY }}" step="1" value="{{ old('day_of_month', $days['own']?->day_of_month ?? $days['platform']->dayOfMonth) }}">
        </x-k.field>
        </div>
        <button class="k-btn k-btn--primary">{{ translate('save_Changes') }}</button>
    </form>
</section>
