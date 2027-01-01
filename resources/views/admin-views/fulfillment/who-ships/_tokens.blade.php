{{-- Several choices found by their names, each a word that can be taken away. Expects $name, $fact, $values, $names and $says. --}}
@php $isTyped = App\Services\Fulfillment\Centre\ChoicesOfAFact::isTyped($fact); @endphp
<div class="k-tokens" data-k-tokens="{{ $isTyped ? '' : route('admin.fulfillment-providers.who-ships.rules.choices', ['fact' => $fact->value]) }}" data-name="{{ $name }}[]" data-none="{{ translate('nothing_by_this_name') }}" data-away="{{ translate('take_away') }}">
    <span class="k-tokens__say">{{ $says }}</span>
    <ul>@foreach ($values as $value)<li><input type="hidden" name="{{ $name }}[]" value="{{ $value }}"><span>{{ $names[$value] ?? $value }}</span></li>@endforeach</ul>
    <input class="form-control" type="text" autocomplete="off" aria-label="{{ translate($fact->labelKey()) }}: {{ $says }}" placeholder="{{ translate($isTyped ? 'type_and_press_enter' : 'find_by_name') }}">
</div>
