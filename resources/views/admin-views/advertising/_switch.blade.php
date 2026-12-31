{{-- One thing the houses are told, with the switch that begins and ends it. --}}
<form class="k-adverts__switch" action="{{ route('admin.advertising.decide') }}" method="post">
    @csrf
    <input type="hidden" name="what" value="{{ $what }}">
    <input type="hidden" name="is_on" value="{{ $isOn ? 0 : 1 }}">
    <div>
        <h2 id="{{ $id }}">{{ $title }}</h2>
        <p>{{ $text }}</p>
    </div>
    <button type="submit" @class(['k-btn', 'k-btn--primary' => !$isOn, 'k-btn--ghost' => $isOn]) @disabled(!$mayDecide || (!$isSettled && !$isOn))>{{ $isOn ? translate('turn_off') : translate('turn_on') }}</button>
    <x-k.badge :tone="$isOn && $isSettled ? 'success' : 'neutral'">{{ $isOn && $isSettled ? translate('switched_on') : translate('switched_off') }}</x-k.badge>
</form>
