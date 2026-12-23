@php
    use App\Services\Marketing\MarketingConsentChoice;

    $marketingConsent = app(MarketingConsentChoice::class);
    $marketingConsentChannels = $marketingConsent->offered() ? $marketingConsent->channels() : [];
    $marketingConsentCustomerId = $marketingConsentCustomerId ?? null;
@endphp

@foreach ($marketingConsentChannels as $marketingConsentChannel)
    <div class="col-12">
        <div class="rtl">
            <label class="custom-control custom-checkbox m-0 d-flex">
                <input type="hidden" name="{{ $marketingConsent->fieldFor($marketingConsentChannel) }}" value="0">
                <input type="checkbox" class="custom-control-input"
                       name="{{ $marketingConsent->fieldFor($marketingConsentChannel) }}" value="1"
                       @checked($marketingConsentCustomerId && $marketingConsent->holdsAGrant(customerId: (int) $marketingConsentCustomerId, channel: $marketingConsentChannel))>
                <span class="custom-control-label">
                    <span>{{ $marketingConsent->sentenceFor(channel: $marketingConsentChannel) }}</span>
                </span>
            </label>
        </div>
    </div>
@endforeach
