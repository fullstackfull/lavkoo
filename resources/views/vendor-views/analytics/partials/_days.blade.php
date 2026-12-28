{{-- Which days the numbers are of: a press for the usual ones, or two days of one's own. --}}
<div class="k-report-ask">
    <div class="k-segments" data-k-segments role="group" aria-label="{{ translate('select_Date') }}">
        @foreach ($ranges as $key => $length)
            <a href="{{ route('vendor.analytics.index', ['range' => $key]) }}" @if ($window->key === $key) aria-current="page" @endif>{{ translate(\App\Services\Analytics\Reporting\Window::make($key)->label()) }}</a>
        @endforeach
    </div>
    <form method="GET" action="{{ route('vendor.analytics.index') }}" class="k-when__days">
        <label class="k-day"><span>{{ translate('from') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="from" value="{{ $window->fromDate() }}" max="{{ now()->toDateString() }}" aria-label="{{ translate('Start_Date') }}" required></label>
        <label class="k-day"><span>{{ translate('to') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="to" value="{{ $window->toDate() }}" max="{{ now()->toDateString() }}" aria-label="{{ translate('End_Date') }}" required></label>
        <button type="submit" class="k-btn {{ $window->key === 'custom' ? 'k-btn--primary' : 'k-btn--secondary' }}">{{ translate('show') }}</button>
    </form>
</div>
