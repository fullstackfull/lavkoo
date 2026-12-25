{{-- Who outside the platform confirmed something, where it is written and on which day. $prefix keeps two forms on one page apart, $who is the words of the first field. --}}
@php $withTheDay ??= true; @endphp
<div class="row g-2 mb-2">
    <div class="col-md-5">
        <label class="form-label fs-12" for="{{ $prefix }}-by">{{ translate($who) }}</label>
        <input class="form-control form-control-sm" id="{{ $prefix }}-by" name="confirmed_by" required maxlength="191">
    </div>
    <div class="col-md-4">
        <label class="form-label fs-12" for="{{ $prefix }}-reference">{{ translate('where_it_is_written_down') }}</label>
        <input class="form-control form-control-sm" id="{{ $prefix }}-reference" name="reference" required maxlength="191">
    </div>
    @if ($withTheDay)
        <div class="col-md-3">
            <label class="form-label fs-12" for="{{ $prefix }}-on">{{ translate('on_which_day') }}</label>
            <input class="form-control form-control-sm" id="{{ $prefix }}-on" name="confirmed_on" type="date" required dir="ltr" max="{{ now()->format('Y-m-d') }}">
        </div>
    @endif
</div>
<x-k.step-up :id="$prefix" />
