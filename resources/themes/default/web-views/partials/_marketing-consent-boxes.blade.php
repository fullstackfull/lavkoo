@php
    use App\Services\Marketing\MarketingConsentChoice;

    $marketingConsent = app(MarketingConsentChoice::class);
    $marketingConsentChannels = $marketingConsent->offered() ? $marketingConsent->channels() : [];
    $marketingConsentCustomerId = $marketingConsentCustomerId ?? null;
@endphp

@foreach ($marketingConsentChannels as $marketingConsentChannel)
    <div class="col-12">
        <label class="lk-choice is-many is-plain">
            <input type="hidden" name="{{ $marketingConsent->fieldFor($marketingConsentChannel) }}" value="0">
            <input type="checkbox" name="{{ $marketingConsent->fieldFor($marketingConsentChannel) }}" value="1"
                   @checked($marketingConsentCustomerId && $marketingConsent->holdsAGrant(customerId: (int) $marketingConsentCustomerId, channel: $marketingConsentChannel))>
            <span class="lk-choice__mark" aria-hidden="true"></span><span class="lk-choice__said">{{ $marketingConsent->sentenceFor(channel: $marketingConsentChannel) }}</span>
        </label>
    </div>
@endforeach
