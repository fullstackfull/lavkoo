@extends('layouts.admin.app')

@section('title', translate('campaigns'))

@section('content')
    @php
        use App\Services\Commerce\CommerceWords;

        $isAsked = $state !== null || request()->filled('search');
        $nameOfThePage = static fn (string $slug): string => match ($slug) {
            'home' => translate('home_page'),
            'categories' => translate('categories'),
            'cart' => translate('cart'),
            'wishlist' => translate('wishlist'),
            'profile' => translate('profile'),
            default => \Illuminate\Support\Str::headline($slug),
        };
        $asFields = static fn ($campaign): array => [
            'id' => $campaign->id,
            'name' => $campaign->name,
            'page' => $campaign->page,
            'priority' => $campaign->priority,
            'starts_at' => $campaign->starts_at?->format('Y-m-d\TH:i'),
            'ends_at' => $campaign->ends_at?->format('Y-m-d\TH:i'),
            'overrides' => $campaign->overrideRows(),
            'storefront_countries' => count($marketChoices ?? []) > 0 ? $campaignMarkets->of($campaign) : [],
        ];
    @endphp
    <x-k.area name="campaigns" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('campaigns')" :subtitle="translate('a_campaign_dresses_the_page_for_its_window_and_hands_it_back_untouched')">
            <x-slot:actions>
                @if ($ready && $editable)
                    <x-k.button variant="primary" icon="plus" data-k-make data-k-new-campaign>{{ translate('new_campaign') }}</x-k.button>
                @endif
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.commerce._nav', ['current' => 'campaigns'])

        @if (!$enabled)
            <x-k.word tone="warning">{{ translate('commerce_experience_is_switched_off') }}. {{ translate('customers_see_the_page_as_it_is_without_any_campaign') }}</x-k.word>
        @endif

        @if (!$ready)
            <x-k.empty scene="parcel" :title="translate('the_campaign_table_has_not_been_migrated_yet')">
                <x-slot:action><code dir="ltr">php artisan migrate</code></x-slot:action>
            </x-k.empty>
        @else
            @if ($shops)
                @include('admin-views.commerce.partials._fronts-of-the-shops')
            @else
                @include('admin-views.commerce.partials._front-and-its-days')
            @endif

            @if ($editable)
                <x-k.maker :open="$campaigns->isEmpty()">
                    <x-k.bench>
                        @include('admin-views.commerce.partials._campaign-form')
                        <x-slot:side>
                            <x-k.look :title="translate('the_page_while_it_runs')" :note="translate('when_the_window_closes_the_base_page_returns_by_itself_nothing_to_restore')">
                                <x-slot:beside><span class="k-look__name" dir="auto" data-k-mirror="name"></span></x-slot:beside>
                                <div class="k-front k-front--made" data-k-front>
                                    <span class="k-front__bar" aria-hidden="true"><i></i><i></i><i></i></span>
                                    @foreach ($slots as $slot)
                                        <div class="k-front__place" data-k-front-place="{{ $slot }}">
                                            <img alt="" hidden>
                                            <span class="k-front__words"><b dir="auto"></b><small dir="auto"></small><em dir="auto"></em></span>
                                            <span class="k-front__none">{{ CommerceWords::of(word: $slot) }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            </x-k.look>
                        </x-slot:side>
                    </x-k.bench>
                </x-k.maker>
            @else
                <x-k.word>{{ translate('you_do_not_have_permission_to_edit_a_theme') }}</x-k.word>
            @endif

            <x-k.data-view class="k-hangings" :title="translate('all_campaigns')" :count="$lines->total()" searchName="search" :searchValue="requestString('search')" :searchPlaceholder="translate('search_by_name')">
                <x-slot:quick>@include('admin-views.commerce.partials._campaigns-by-state')</x-slot:quick>
                <ul class="k-hung">
                    @foreach ($lines as $campaign)
                        @include('admin-views.commerce.partials._campaign')
                    @endforeach
                </ul>
                @if ($lines->isEmpty())
                    <x-k.empty :scene="$isAsked ? 'search_none' : 'megaphone'" :title="$isAsked ? translate('no_campaign_matches_what_you_asked_for') : translate('no_campaigns_yet')"
                               :text="$isAsked ? null : translate('hang_a_picture_or_a_shelf_of_products_in_the_page_for_a_few_days')">
                        @if ($editable && !$isAsked)
                            <x-slot:action><x-k.button variant="primary" icon="plus" data-k-make>{{ translate('new_campaign') }}</x-k.button></x-slot:action>
                        @endif
                    </x-k.empty>
                @endif
                @if ($lines->hasPages())
                    <x-slot:pager>
                        <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $lines->firstItem() }}–{{ $lines->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $lines->total() }}</span></span>
                        <div>{!! $lines->appends(request()->except('page'))->links() !!}</div>
                    </x-slot:pager>
                @endif
            </x-k.data-view>
        @endif
    </div>
@endsection
