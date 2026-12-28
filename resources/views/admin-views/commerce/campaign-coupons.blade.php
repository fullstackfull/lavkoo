@extends('layouts.admin.app')

@section('title', translate('coupons_of_the_campaign'))

@section('content')
    @php
        use App\Services\Commerce\CampaignCalendar;
        use App\Services\Storefront\StorefrontChoice;

        $stands = CampaignCalendar::stateOf(campaign: $campaign);
        $isOpen = $stands === CampaignCalendar::LIVE;
        $picture = collect($campaign->overrideRows())->map(static fn (array $row): ?string => CampaignCalendar::pictureOf(section: $row['section'] ?? []))->filter()->first();
        $takesOff = static fn ($coupon): string => $coupon->coupon_type === 'free_delivery' ? translate('free_delivery') : $amounts[$coupon->id]['discount'];
        $chosen = $couponsOfMarket->flatten(1)->filter(static fn ($coupon): bool => in_array($coupon->id, $linked, true));
        $howManyCoupons = $couponsOfMarket->flatten(1)->count();
        $day = static fn ($moment): string => dateForItsReaders($moment, $moment->isCurrentYear() ? 'j M' : 'j M Y');
    @endphp
    <x-k.area name="campaigns" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('coupons_of_the_campaign')" :subtitle="translate('a_coupon_chosen_here_can_be_used_only_while_this_campaign_runs_in_its_market_its_amounts_and_limits_are_changed_on_the_coupon_screen')" />
        @include('admin-views.commerce._nav', ['current' => 'campaigns'])

        <form action="{{ route('admin.commerce.campaigns.coupons.update', ['id' => $campaign->id]) }}" method="post" data-k-coupons-of-a-campaign>
            @csrf
            <section class="k-pane k-night k-stage k-purse {{ $isOpen ? 'is-open' : '' }}">
                <div class="k-purse__said">
                    <h2 dir="auto">{{ $campaign->name }}</h2>
                    <p>@include('admin-views.commerce.partials._state-of-a-campaign')
                        @if ($campaign->starts_at)<span>{{ translate('from') }} {{ $day($campaign->starts_at) }}</span>@endif
                        @if ($campaign->ends_at)<span>{{ translate('to') }} {{ $day($campaign->ends_at) }}</span>@endif
                    </p>
                    <p class="k-purse__open"><x-k.icon :name="$isOpen ? 'check' : 'lock'" :size="19" />{{ $isOpen ? translate('customers_can_use_its_coupons_now') : translate('its_coupons_are_closed_until_it_runs') }}</p>
                </div>
                <div class="k-purse__pocket">
                    <ul data-k-pocket>
                        @foreach ($chosen as $coupon)
                            <li data-k-in="{{ $coupon->id }}" class="{{ mb_strlen($takesOff($coupon)) > 7 ? 'is-long' : '' }}"><b dir="auto">{{ $takesOff($coupon) }}</b><span dir="ltr">{{ $coupon->code }}</span></li>
                        @endforeach
                    </ul>
                    <div class="k-purse__front" @if ($picture) style="--k-picture:url('{{ $picture }}')" @endif>
                        <p data-k-pocket-count="{{ translate('coupons_in_the_campaign') }}" aria-live="polite">{{ translate('coupons_in_the_campaign') }}: <b class="k-num">{{ $chosen->count() }}</b></p>
                    </div>
                </div>
            </section>

            @if ($howManyCoupons > 12)
                <div class="k-stubs__tools"><label class="k-find"><x-k.icon name="search" :size="17" /><input type="search" class="form-control" data-k-find-in=".k-stub-pick" placeholder="{{ translate('search_by_name_or_code') }}" aria-label="{{ translate('search_by_name_or_code') }}"></label></div>
            @endif

            @forelse ($couponsOfMarket as $market => $coupons)
                <section class="k-stubs" id="coupons-of-{{ $market }}">
                    <h2 class="k-title"><x-k.flag :market="$market" :size="22" /> {{ StorefrontChoice::nameOf(country: $market) }} <small class="k-num">{{ $coupons->count() }}</small>
                        @if (!in_array($market, $marketsOfTheCampaign, true))
                            <x-k.badge tone="warning">{{ translate('the_campaign_does_not_run_in_this_market') }}</x-k.badge>
                        @endif
                    </h2>
                    <div class="k-stubs__grid">
                        @foreach ($coupons->sortBy(static fn ($coupon): bool => !in_array($coupon->id, $linked, true)) as $coupon)
                            @php($spend = $spending[$coupon->id])
                            @php($rule = $items[$coupon->id])
                            <label class="k-stub-pick {{ $coupon->status ? '' : 'is-off' }}" for="coupon-{{ $coupon->id }}" data-k-off="{{ $takesOff($coupon) }}" data-k-code="{{ $coupon->code }}">
                                <input type="checkbox" data-k-name="{{ $coupon->code }}" name="coupons[]" value="{{ $coupon->id }}" id="coupon-{{ $coupon->id }}"
                                       @checked(in_array($coupon->id, $linked, true))>
                                <span class="k-stub-pick__off {{ mb_strlen($takesOff($coupon)) > 5 ? 'is-long' : '' }}"><b dir="auto">{{ $takesOff($coupon) }}</b><i aria-hidden="true"><x-k.icon name="check" :size="16" /></i></span>
                                <span class="k-stub-pick__said">
                                    <strong dir="auto">{{ $coupon->title }}</strong>
                                    <code dir="ltr">{{ $coupon->code }}</code>
                                    <span class="k-stub-pick__terms">
                                        <span>{{ translate('minimum_purchase') }}: <bdi>{{ $amounts[$coupon->id]['minimumPurchase'] }}</bdi></span>
                                        @if ($coupon->limit)<span>{{ translate('uses_for_one_customer') }}: <bdi class="k-num">{{ $coupon->limit }}</bdi></span>@endif
                                        @if ($spend !== null)<span>{{ translate('budget') }}: <bdi>{{ $spend['budget'] }}</bdi></span><span>{{ translate('spent_of_it') }}: <bdi>{{ $spend['spent'] }}</bdi></span>@endif
                                        @if ($rule === null)
                                            <span>{{ translate('all_products') }}</span>
                                        @else
                                            @if (count($rule['products']))<span>{{ translate('products') }}: <bdi class="k-num">{{ count($rule['products']) }}</bdi></span>@endif
                                            @if (count($rule['categories']))<span>{{ translate('categories') }}: <bdi class="k-num">{{ count($rule['categories']) }}</bdi></span>@endif
                                            @if (count($rule['brands']))<span>{{ translate('brands') }}: <bdi class="k-num">{{ count($rule['brands']) }}</bdi></span>@endif
                                        @endif
                                        @if ($coupon->start_date?->isFuture())<span>{{ translate('from') }} {{ $day($coupon->start_date) }}</span>@endif
                                        @if ($coupon->expire_date)<span>{{ translate('valid_until') }} {{ $day($coupon->expire_date) }}</span>@endif
                                    </span>
                                    @if (!$coupon->status)
                                        <x-k.badge>{{ translate('inactive') }}</x-k.badge>
                                    @endif
                                    @if (in_array($coupon->id, $waiting, true))
                                        <x-k.badge tone="warning">{{ translate('closed_until_a_campaign_of_it_runs') }}</x-k.badge>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                </section>
            @empty
                <x-k.empty scene="ticket" :title="translate('no_coupon_of_a_market_of_this_campaign_can_be_chosen_yet')" />
            @endforelse
            <p class="k-stubs__none" data-k-find-none hidden>{{ translate('no_coupon_matches_what_you_wrote') }}</p>

            <x-k.save>
                <a href="{{ route('admin.commerce.campaigns.index') }}" class="btn btn-secondary px-4">{{ translate('all_campaigns') }}</a>
                <button type="submit" class="btn btn-primary px-4">{{ translate('save_Changes') }}</button>
            </x-k.save>
        </form>
    </div>
@endsection
