{{-- Who outside the platform confirmed something, where it is written and on which day. $prefix keeps two forms on one page apart, $who is what the first field is called. --}}
@php $withTheDay ??= true; @endphp
<div class="k-askings">
    <x-k.field :label="$who" :for="$prefix . '-by'" required>
        <input class="form-control" id="{{ $prefix }}-by" name="confirmed_by" required maxlength="191">
    </x-k.field>
    <x-k.field :label="translate('where_it_is_written_down')" :for="$prefix . '-reference'" required>
        <input class="form-control" id="{{ $prefix }}-reference" name="reference" required maxlength="191">
    </x-k.field>
    @if ($withTheDay)
        <x-k.field :label="translate('on_which_day')" :for="$prefix . '-on'" required>
            <label class="k-day k-day--field"><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input id="{{ $prefix }}-on" name="confirmed_on" type="date" required max="{{ now()->format('Y-m-d') }}" aria-label="{{ translate('on_which_day') }}"></label>
        </x-k.field>
    @endif
</div>
