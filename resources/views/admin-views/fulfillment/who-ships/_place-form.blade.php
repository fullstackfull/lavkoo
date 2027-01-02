{{-- One place parcels leave from. Expects $place, $mark (its code, or "new"), $isAramex and $to. --}}
@php
    use App\Services\Fulfillment\Centre\NameOfACountry;

    $isMine = old('code_of_the_form') === $mark;
    $says = static fn (string $word): string => (string) ($isMine ? old($word) : ($place[$word] ?? ''));
    $isOn = static fn (string $word): bool => filter_var($isMine ? old($word) : ($place[$word] ?? false), FILTER_VALIDATE_BOOLEAN);
    $wrong = static fn (string $word): ?string => $isMine ? ($errors->first($word) ?: null) : null;
    $words = ['name' => [120, true]] + ($isAramex ? ['contact' => [100, true], 'company' => [100, false], 'phone' => [30, true], 'email' => [120, false], 'line1' => [200, true], 'line2' => [200, false], 'city' => [100, true], 'state' => [100, false], 'post_code' => [20, false]] : []);
@endphp
<form method="POST" action="{{ route('admin.fulfillment-providers.who-ships.needs.place', [...$at, ...($mark === 'new' ? [] : [$mark])]) }}">@csrf
    <input type="hidden" name="code_of_the_form" value="{{ $mark }}">
    <div class="k-fields">
        @foreach ($words as $word => [$most, $isRequired])
            <x-k.field :label="translate('place_' . $word)" :for="'k-' . $mark . '-' . $word" :error="$wrong($word)" :required="$isRequired"><input class="form-control" id="k-{{ $mark }}-{{ $word }}" name="{{ $word }}" value="{{ $says($word) }}" maxlength="{{ $most }}" @if (in_array($word, ['phone', 'email', 'post_code'], true)) dir="ltr" @endif @required($isRequired)></x-k.field>
        @endforeach
        <x-k.field :label="translate('place_country')" :for="'k-' . $mark . '-country'" :error="$wrong('country')" required>
            <select class="form-select" id="k-{{ $mark }}-country" name="country" required>@foreach (NameOfACountry::all() as $code => $country)<option value="{{ $code }}" @selected($says('country') === (string) $code)>{{ $country }}</option>@endforeach</select>
        </x-k.field>
        @if ($isAramex)
            @foreach (\App\Services\Fulfillment\Centre\NeedsOfAnAccount::HOURS as $hour)
                <x-k.field :label="translate('place_' . $hour)" :for="'k-' . $mark . '-' . $hour" :error="$wrong($hour)"><input class="form-control" type="time" id="k-{{ $mark }}-{{ $hour }}" name="{{ $hour }}" value="{{ $says($hour) }}"></x-k.field>
            @endforeach
        @endif
    </div>
    <div class="k-leave__says">
        @foreach ($isAramex ? ['is_used', 'packed_by_another', 'accepts_our_waybill'] : ['is_used'] as $switch)
            <label><input class="form-check-input" type="checkbox" name="{{ $switch }}" value="1" @checked($isOn($switch))> {{ translate('place_' . $switch) }}</label>
        @endforeach
    </div>
    <x-k.step-up :id="'k-place-' . $mark" action="credential_change" />
    <x-k.button type="submit">{{ translate('save') }}</x-k.button>
</form>
