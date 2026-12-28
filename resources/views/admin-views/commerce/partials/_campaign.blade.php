{{-- One campaign: what it hangs, where and how long, whom it reached, and the one thing to do with it next. Pass $campaign. --}}
@php
    use App\Services\Commerce\CampaignCalendar;
    use App\Services\Commerce\CommerceWords;

    $stands = CampaignCalendar::stateOf(campaign: $campaign);
    $rows = $campaign->overrideRows();
    $mayBeSet = [
        'active' => [translate('put_it_up_now'), 'play'],
        'scheduled' => [translate('put_it_up_on_its_day'), 'calendar'],
        'paused' => [translate('pause'), 'pause'],
        'ended' => [translate('take_it_down'), 'archive'],
    ];
    $next = match ($stands) {
        CampaignCalendar::LIVE, CampaignCalendar::COMING => 'paused',
        CampaignCalendar::PAUSED => 'active',
        CampaignCalendar::DRAFT => $campaign->starts_at?->isFuture() ? 'scheduled' : 'active',
        default => null,
    };
    $day = static fn ($moment): string => dateForItsReaders($moment, $moment->isCurrentYear() ? 'j M, H:i' : 'j M Y, H:i');
@endphp
<li class="k-hung__one is-{{ $stands }}" id="campaign-{{ $campaign->id }}">
    <span class="k-hung__picture">
        @if ($rows)@include('admin-views.commerce.partials._what-hangs', ['section' => $rows[0]['section'] ?? []])@else<x-k.icon name="image" :size="22" />@endif
        @if (count($rows) > 1)<b class="k-num" dir="ltr">+{{ count($rows) - 1 }}</b>@endif
    </span>
    <div class="k-hung__said">
        <h3 dir="auto">{{ $campaign->name }}</h3>
        <p>
            <x-k.badge :tone="['live' => 'success', 'coming' => 'info', 'paused' => 'warning', 'draft' => 'neutral', 'over' => 'neutral'][$stands]">{{ match ($stands) {
                'live' => translate('running_now'),
                'coming' => translate('upcoming'),
                'paused' => translate('paused'),
                'draft' => translate('draft'),
                'over' => $campaign->status === 'cancelled' ? translate('cancelled') : translate('ended'),
            } }}</x-k.badge>
            @if (count($marketChoices ?? []) > 0)@include('admin-views.deal.partials._markets-of', ['promotionMarkets' => $campaignMarkets, 'promotion' => $campaign])@endif
        </p>
        <p class="k-hung__places">
            @forelse ($rows as $row)
                <span><b>{{ CommerceWords::of(word: $row['slot'] ?? '') }}</b>{{ CommerceWords::of(word: $row['section']['type'] ?? '') }}</span>
            @empty
                <span>{{ translate('it_hangs_nothing_yet') }}</span>
            @endforelse
            @if ($campaign->page !== 'home')<span>{{ $nameOfThePage($campaign->page) }}</span>@endif
            <span>{{ translate('priority') }}: <b class="k-num">{{ $campaign->priority }}</b></span>
            @if (($campaignReach = $reach->campaignVisitors($campaign->id)) !== null)<span>{{ translate('customers_who_saw_it_in_30_days') }}: <b class="k-num">{{ number_format($campaignReach) }}</b></span>@endif
        </p>
    </div>
    <dl class="k-hung__days">
        <div><dt>{{ translate('from') }}</dt><dd>{{ $campaign->starts_at ? $day($campaign->starts_at) : translate('the_moment_it_is_put_up') }}</dd></div>
        <div><dt>{{ translate('to') }}</dt><dd>{{ $campaign->ends_at ? $day($campaign->ends_at) : translate('until_it_is_taken_down') }}</dd></div>
        @if ($stands === CampaignCalendar::LIVE && $campaign->ends_at)
            @php $left = (int) ceil(now()->diffInDays($campaign->ends_at)); $long = $campaign->starts_at ? max(1, $campaign->starts_at->diffInHours($campaign->ends_at)) : null; @endphp
            <div class="k-hung__left">
                @if ($long)<i style="--k-at:{{ round($campaign->starts_at->diffInHours(now()) / $long * 100, 1) }}" aria-hidden="true"></i>@endif
                <span>{{ translate('days_left') }}: <span class="k-num">{{ $left }}</span></span>
            </div>
        @endif
    </dl>
    <div class="k-hung__do">
        @if ($mayLinkCoupons)
            <a href="{{ route('admin.commerce.campaigns.coupons.index', ['id' => $campaign->id]) }}" class="k-hung__coupons" data-k-tip="{{ translate('coupons_of_the_campaign') }}">
                <x-k.icon name="ticket" :size="17" /><span>{{ translate('coupons') }}</span>@if ($howManyCoupons[$campaign->id] ?? 0)<b class="k-num">{{ $howManyCoupons[$campaign->id] }}</b>@endif
            </a>
        @endif
        @if ($editable)
            @if ($next)
                <button type="submit" form="campaign-{{ $campaign->id }}-{{ $next }}" class="k-btn {{ $next === 'paused' ? 'k-btn--secondary' : 'k-btn--primary' }} k-btn--sm"><x-k.icon :name="$mayBeSet[$next][1]" :size="15" /> {{ $mayBeSet[$next][0] }}</button>
            @endif
            <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon cp-edit" data-campaign="{{ json_encode($asFields($campaign)) }}" data-k-tip="{{ translate('edit') }}" aria-label="{{ translate('edit') }}: {{ $campaign->name }}"><x-k.icon name="edit" :size="16" /></button>
            <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" popovertarget="campaign-{{ $campaign->id }}-more" aria-label="{{ translate('more') }}: {{ $campaign->name }}"><x-k.icon name="more" :size="17" /></button>
            <div class="k-more" popover id="campaign-{{ $campaign->id }}-more">
                @foreach ($mayBeSet as $status => [$label, $icon])
                    @if ($campaign->status !== $status)
                        <form action="{{ route('admin.commerce.campaigns.update') }}" method="post" id="campaign-{{ $campaign->id }}-{{ $status }}">
                            @csrf
                            <input type="hidden" name="id" value="{{ $campaign->id }}">
                            <input type="hidden" name="status" value="{{ $status }}">
                            <button type="submit"><x-k.icon :name="$icon" :size="16" />{{ $label }}</button>
                        </form>
                    @endif
                @endforeach
                <form action="{{ route('admin.commerce.campaigns.delete') }}" method="post" id="campaign-{{ $campaign->id }}-delete">
                    @csrf
                    <input type="hidden" name="id" value="{{ $campaign->id }}">
                    <button type="button" class="is-danger delete-data" data-id="campaign-{{ $campaign->id }}-delete"><x-k.icon name="trash" :size="16" />{{ translate('delete') }}</button>
                </form>
            </div>
        @endif
    </div>
</li>
