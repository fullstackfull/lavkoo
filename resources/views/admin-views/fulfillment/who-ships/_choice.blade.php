{{-- The owner's own answer for a road, and the button that turns it. Expects $answer, $said, $what (road or cash), $mayChange, $standing and $service. --}}
@include('admin-views.fulfillment.who-ships._fact', ['said' => $said, 'note' => $answer->isAsBefore && $said === null ? translate('goes_on_by_its_own_settings') : null])
@if ($mayChange)
    @php $isOpen = $said === true || ($said === null && ($what === 'cash' ? $answer->takesCash : $answer->isOpen)); @endphp
    <form method="POST" action="{{ route('admin.fulfillment-providers.who-ships.roads.choose', array_filter([$standing->account->provider, $standing->account->id, 'service' => $service])) }}">
        @csrf
        <input type="hidden" name="from" value="{{ $answer->from }}"><input type="hidden" name="to" value="{{ $answer->to }}"><input type="hidden" name="what" value="{{ $what }}"><input type="hidden" name="is_open" value="{{ $isOpen ? 0 : 1 }}">
        <x-k.step-up :id="'k-' . $what . '-' . $answer->from . $answer->to" action="integration_switch" />
        <x-k.button variant="secondary" size="sm" type="submit">{{ translate($isOpen ? 'close_it' : 'choose_it') }}</x-k.button>
    </form>
@endif
