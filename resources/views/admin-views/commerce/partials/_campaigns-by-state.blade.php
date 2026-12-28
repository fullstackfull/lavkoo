{{-- The list by how its campaigns stand. Pass $howMany, $state and $market. --}}
@php
    use App\Services\Commerce\CampaignCalendar;

    $kept = array_filter(['market' => $market && request()->filled('market') ? $market : null, 'search' => requestString('search')]);
    $names = [
        CampaignCalendar::LIVE => translate('running_now'),
        CampaignCalendar::COMING => translate('upcoming'),
        CampaignCalendar::PAUSED => translate('paused'),
        CampaignCalendar::DRAFT => translate('drafts'),
        CampaignCalendar::OVER => translate('ended'),
    ];
@endphp
<a class="k-quick" href="{{ route('admin.commerce.campaigns.index', $kept) }}" @if ($state === null) aria-current="true" @endif>{{ translate('all') }}</a>
@foreach ($names as $key => $name)
    @if ($howMany[$key] || $state === $key)
        <a class="k-quick" href="{{ route('admin.commerce.campaigns.index', ['state' => $key, ...$kept]) }}" @if ($state === $key) aria-current="true" @endif>{{ $name }}: <span class="k-num">{{ $howMany[$key] }}</span></a>
    @endif
@endforeach
