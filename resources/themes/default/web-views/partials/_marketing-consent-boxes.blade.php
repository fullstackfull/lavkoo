@php
    use App\Services\Marketing\MarketingConsentChoice;

    $marketingConsent = app(MarketingConsentChoice::class);
    $marketingConsentChannels = $marketingConsent->offered() ? $marketingConsent->channels() : [];
    $marketingConsentCustomerId = $marketingConsentCustomerId ?? null;
@endphp

@foreach ($marketingConsentChannels as $marketingConsentChannel)
    <x-lk.choice many plain class="col-12">
        <x-slot:input>
            <input type="hidden" name="{{ $marketingConsent->fieldFor($marketingConsentChannel) }}" value="0">
            <input type="checkbox" name="{{ $marketingConsent->fieldFor($marketingConsentChannel) }}" value="1"
                   @checked($marketingConsentCustomerId && $marketingConsent->holdsAGrant(customerId: (int) $marketingConsentCustomerId, channel: $marketingConsentChannel))>
        </x-slot:input>
        {{ $marketingConsent->sentenceFor(channel: $marketingConsentChannel) }}
    </x-lk.choice>
@endforeach
