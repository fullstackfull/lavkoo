{{-- The hour something was promised for: how late it is, or what is left of the time. It goes on counting while one looks. --}}
@php
    use App\Services\SellerCenter\Copy;
    use App\Services\SellerCenter\Shell;

    $dueAt = $at === null ? null : \Illuminate\Support\Carbon::parse($at);
    $minutesLeft = $dueAt === null ? null : (int) round(($dueAt->getTimestamp() - now()->getTimestamp()) / 60);
    $dueWords = $dueAt === null ? [] : ['at' => $dueAt->getTimestamp(), 'late' => translate('late_by_time'), 'left' => translate('time_left'), 'lang' => Shell::locale(), 'and' => translate('one_time_and_another')];
@endphp
@if ($dueAt !== null)
    <time class="k-due {{ $minutesLeft < 0 ? 'is-late' : ($minutesLeft < 1440 ? 'is-near' : '') }}" datetime="{{ $dueAt->toIso8601String() }}" data-k-tip="{{ dateForItsReaders($dueAt, 'l j F, g:i A') }}">
        <b data-k-until="{{ json_encode($dueWords, JSON_UNESCAPED_UNICODE) }}">{{ Copy::line($minutesLeft < 0 ? 'late_by_time' : 'time_left', ['time' => Copy::duration(abs($minutesLeft))]) }}</b>
        @if ($withDay ?? true)<small>{{ translate('promised_for') }} <span>{{ dateForItsReaders($dueAt, 'j M, g:i A') }}</span></small>@endif
    </time>
@endif
