{{-- What a carrier can do for this account, sorted by what is between it and the shop. Expects $readiness. --}}
@php
    use App\Services\Fulfillment\Data\CapabilityState;

    $can = collect($readiness->capabilities)->groupBy('state');
    $sorts = [
        CapabilityState::ENABLED => ['it_does_this_now', 'check'], CapabilityState::READY_DISABLED => ['it_could_once_switched_on', 'pause'],
        CapabilityState::NEEDS_CONFIGURATION => ['it_waits_for_its_details', 'key'], CapabilityState::UNVERIFIED => ['it_waits_for_a_proof', 'search'],
        CapabilityState::UNDOCUMENTED => ['the_carrier_does_not_offer_it', 'minus'], CapabilityState::NOT_USED => ['left_out_on_purpose', 'minus'],
    ];
@endphp
<div class="k-abilities">
    @foreach ($sorts as $state => [$word, $sign])
        @if ($can->has($state))
            @php $reasons = $can[$state]->pluck('reason')->filter()->unique(); @endphp
            <section class="is-{{ $state }}">
                <h4><x-k.icon :name="$sign" :size="15" />{{ translate($word) }}<span class="k-num">{{ $can[$state]->count() }}</span></h4>
                {{-- One reason for all of them is said once. --}}
                @if ($reasons->count() === 1)<p>{{ translate($reasons->first()) }}</p>@endif
                <ul>@foreach ($can[$state] as $capability)<li>{{ translate('capability_' . $capability->key) }}@if ($capability->reason && $reasons->count() > 1)<small>{{ translate($capability->reason) }}</small>@endif</li>@endforeach</ul>
            </section>
        @endif
    @endforeach
</div>
