@extends('layouts.admin.app')

@section('title', translate('subscriber_list'))

@section('content')
    @php
        use App\Services\Marketing\MarketingConsentGate;
        use App\Services\Privacy\ConsentRules;
        use App\Services\Storefront\StorefrontChoice;
        use Illuminate\Support\Carbon;

        $hasMarkets = count($marketChoices ?? []) > 0;
        $listsOf = $market ? [$market] : ConsentRules::countries();
        $days = requestString('subscription_date');
        $first = requestString('choose_first');
        $kept = array_filter(['searchValue' => requestString('searchValue'), 'subscription_date' => $days, 'sort_by' => requestString('sort_by'), 'choose_first' => $first, 'market' => $market]);
        $without = static fn (string $name): string => route('admin.customer.subscriber-list', array_diff_key($kept, [$name => true]));
        $applied = array_filter([
            'subscription_date' => $days ? [translate('Subscription_Date'), $days] : null,
            'sort_by' => request('sort_by') === 'asc' ? [translate('Sort_By'), translate('Sort_By_Oldest')] : null,
            'choose_first' => $first ? [translate('only_the_first_so_many'), number_format((int) $first)] : null,
        ]);
    @endphp
    <x-k.area name="customers" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('subscriber_list')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary"
                   href="{{ route('admin.customer.subscriber-list.export', ['sort_by' => request('sort_by'), 'choose_first' => request('choose_first'), 'subscription_date' => request('subscription_date'), 'searchValue' => request('searchValue'), 'market' => request('market')]) }}">
                    <x-k.icon name="download" :size="15" /> {{ translate('export') }}
                </a>
            </x-slot:actions>
        </x-k.page-header>

        <section class="k-letter" aria-labelledby="k-letter-to">
            <div class="k-letter__to">
                <p class="k-num">{{ number_format($totalSubscribers) }}</p>
                <h2 id="k-letter-to">{{ translate('people_who_asked_for_our_letters') }}</h2>
                @if ($market)
                    <p><bdi>{{ StorefrontChoice::nameOf(country: $market) }}</bdi></p>
                @endif
            </div>
            @if ($hasMarkets)
                <nav class="k-letter__stamps" aria-label="{{ translate('market') }}">
                    @foreach ($readersOfEach as $country => $readers)
                        <a @class(['k-stamp', 'is-empty' => $readers === 0]) href="{{ $market === $country ? $without('market') : route('admin.customer.subscriber-list', ['market' => $country] + $kept) }}" @if ($market === $country) aria-current="true" @endif style="--k-i: {{ $loop->index }}">
                            <span class="k-stamp__paper"><b class="k-num">{{ number_format($readers) }}</b>@include('admin-views.customer.partials._country', ['isStamp' => true])</span>
                            @if ($market === $country)
                                <svg class="k-stamp__mark" viewBox="0 0 120 60" aria-hidden="true"><circle cx="30" cy="30" r="24" /><circle cx="30" cy="30" r="17" /><path d="M58 16q8-6 16 0t16 0 16 0 14 0M58 26q8-6 16 0t16 0 16 0 14 0M58 36q8-6 16 0t16 0 16 0 14 0M58 46q8-6 16 0t16 0 16 0 14 0" /></svg>
                            @endif
                        </a>
                    @endforeach
                </nav>
            @endif
        </section>
        @if ($isListed = array_filter($listsOf, MarketingConsentGate::theListIsAnAnswerIn(...)))
            <p class="k-note">{{ translate('who_is_on_this_list_is_written_to_until_they_say_no') }}</p>
        @endif
        @if (array_diff($listsOf, $isListed) && app(MarketingConsentGate::class)->enabled())
            <p class="k-note">{{ translate('where_the_law_asks_first_only_who_said_yes_is_written_to') }}</p>
        @endif

        <x-k.data-view :title="translate('addresses')" :count="$subscriberList->total()" searchName="searchValue" :searchValue="requestString('searchValue')" :searchPlaceholder="translate('search_by_email')">
            <x-slot:actions>
                @foreach ($applied as $name => [$label, $asked])
                    <x-k.chip :key="$label" :without="$without($name)"><bdi>{{ $asked }}</bdi></x-k.chip>
                @endforeach
                <x-k.button variant="secondary" icon="filter" data-bs-toggle="offcanvas" data-bs-target="#subscriber-filter">
                    {{ translate('Filter') }}
                    @if ($applied)<span class="k-count k-num">{{ count($applied) }}</span>@endif
                </x-k.button>
            </x-slot:actions>

            @if ($subscriberList->isEmpty())
                <x-k.empty icon="customers" :scene="$kept ? 'search_none' : 'megaphone'" :title="translate('no_subscriber_found')" :text="request('searchValue') ? translate('no_subscriber_matches_your_search') : null" />
            @else
                <div class="k-readers">
                    @foreach (collect($subscriberList->items())->groupBy(static fn (mixed $reader): string => Carbon::parse($reader->created_at)->toDateString()) as $day => $readers)
                        <section aria-labelledby="k-readers-{{ $day }}">
                            <h3 id="k-readers-{{ $day }}">{{ dateForItsReaders(Carbon::parse($day), 'j F Y') }}</h3>
                            <ul>
                                @foreach ($readers as $item)
                                    <li>
                                        <a href="mailto:{{ $item->email }}" dir="ltr">{{ $item->email }}</a>
                                        <span>@if ($hasMarkets && !$market)@include('admin-views.customer.partials._country', ['country' => $newsletterMarkets->of($item->storefront_country ?? null)]) @endif<time class="k-num" datetime="{{ Carbon::parse($item->created_at)->toIso8601String() }}">{{ Carbon::parse($item->created_at)->format('H:i') }}</time></span>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                </div>
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $subscriberList->firstItem() }}–{{ $subscriberList->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $subscriberList->total() }}</span>
                    </span>
                    <div>{!! $subscriberList->appends(request()->except('page'))->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
    @include('admin-views.customer.partials.offcanvas._subscriber-filter')
@endsection

@push('script')
    <script type="text/javascript">
        changeInputTypeForDateRangePicker($('input[name="subscription_date"]'));
    </script>
@endpush
