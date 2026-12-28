{{-- Two days of one's own. The section stays; only the days change. --}}
<details class="k-visits__days" data-k-between>
    <summary @class(['k-round', 'k-round--lamp' => $window->key === 'custom']) aria-label="{{ translate('between_two_days') }}" data-k-tip="{{ translate('between_two_days') }}"><x-k.icon name="calendar" /></summary>
    <form method="GET" action="{{ route('admin.analytics.section', ['section' => $section]) }}">
        <label class="k-day"><span>{{ translate('from') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="from" value="{{ $window->fromDate() }}" max="{{ now()->toDateString() }}" aria-label="{{ translate('Start_Date') }}" required></label>
        <label class="k-day"><span>{{ translate('to') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="to" value="{{ $window->toDate() }}" max="{{ now()->toDateString() }}" aria-label="{{ translate('End_Date') }}" required></label>
        <button type="submit" class="k-btn k-btn--primary">{{ translate('show') }}</button>
    </form>
</details>
