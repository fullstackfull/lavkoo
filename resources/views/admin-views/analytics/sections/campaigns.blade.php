{{-- Campaign links: a short link and its code to scan for every campaign, and what each of them brought back. A link of another service counts who pressed it and nothing more, because it never sees the shop. --}}
@php
    use App\Services\Analytics\CampaignService;
    use App\Services\Analytics\Reporting\WordsOfTheVisits;
@endphp
@if (!$data['ready'])
    <section class="k-pane"><x-k.empty icon="link" :title="translate('analytics_is_not_installed')" :text="translate('run_php_artisan_migrate_to_create_the_campaign_tables')" /></section>
@else
    @php
        $links = app(CampaignService::class);
        $campaigns = collect($data['campaigns']);
        $best = $campaigns->where('row.orders', '>', 0)->sortByDesc('row.orders')->first();
        $appLinks = $data['app_links'];
        $lately = collect($data['per_day']['rows'] ?? [])->keyBy('key');
    @endphp
    <header class="k-came-back">
        @if ($best)
            <p class="k-came-back__best"><span>{{ translate('brought_the_most_orders_since_it_began') }}</span><strong><bdi>{{ $best['row']->name }}</bdi></strong><small>{{ translate('orders') }}: <b class="k-num">{{ number_format($best['row']->orders) }}</b></small></p>
        @endif
        <x-k.button variant="primary" icon="plus" data-k-make>{{ translate('build_a_campaign_link') }}</x-k.button>
    </header>

    <x-k.maker :open="$data['campaigns'] === [] || $errors->any() || old('destination_url') !== null">
        <x-k.bench>
            <form method="POST" action="{{ route('admin.analytics.campaign.store') }}" class="k-pane k-sheet k-campaign-form">
                @csrf
                @include('admin-views.analytics.partials._campaign-fields')
                <x-k.save :making="true"><x-k.button variant="primary" type="submit">{{ translate('create_the_link') }}</x-k.button></x-k.save>
            </form>
            <x-slot:side>
                <div class="k-came k-came--making">
                    <span class="k-came__code" aria-hidden="true"><x-k.icon name="qr" :size="64" /></span>
                    <div class="k-came__who">
                        <h3 data-k-mirror="name" data-k-empty="{{ translate('campaign_name') }}"></h3>
                        <p class="k-came__address" dir="ltr">?utm_source=<b data-k-mirror="utm_source" data-k-empty="…"></b>&utm_medium=<b data-k-mirror="utm_medium" data-k-empty="…"></b>&utm_campaign=<b data-k-mirror="utm_campaign" data-k-empty="…"></b></p>
                        <p class="k-note">{{ translate('the_short_link_and_its_code_are_made_when_you_save') }}</p>
                    </div>
                </div>
            </x-slot:side>
        </x-k.bench>
    </x-k.maker>

    <section class="k-came-back__list" aria-label="{{ translate('campaign_links') }}">
        @if ($campaigns->isNotEmpty())<p class="k-legend k-came-back__key"><span><i class="k-came__since" aria-hidden="true"></i>{{ translate('since_the_campaign_began') }}</span><span><i class="k-came__lately" aria-hidden="true"></i>{{ translate('of_it_in_the_chosen_days') }}</span></p>@endif
        @forelse ($data['campaigns'] as $item)
            @php
                $campaign = $item['row'];
                $isRunning = $campaign->is_active && !$item['expired'];
                $took = $data['has_one_money']
                    ? ($campaign->revenue > 0 ? [amountWithCode(amount: $campaign->revenue, currencyCode: $data['currency_code'])] : [])
                    : collect($data['earned'][$campaign->id] ?? [])->map(static fn (array $sum, string $code): string => amountWithCode(amount: $sum['revenue'], currencyCode: $code))->values()->all();
                $widest = max(1, $campaign->clicks, $campaign->sessions);
                $here = $lately[$campaign->id] ?? ['sessions' => 0, 'orders' => 0];
            @endphp
            <article @class(['k-came', 'is-resting' => !$isRunning])>
                <a class="k-came__code" href="{{ route('admin.analytics.campaign.qr', ['id' => $campaign->id]) }}" target="_blank" rel="noopener" data-k-tip="{{ translate('open_the_qr_at_full_size') }}" aria-label="{{ translate('open_the_qr_at_full_size') }}: {{ $campaign->name }}">
                    {!! $links->qrSvg($campaign->code, 96) !!}
                </a>
                <div class="k-came__who">
                    <h3><bdi>{{ $campaign->name }}</bdi>
                        @if ($item['expired'])<x-k.badge tone="warning">{{ translate('expired') }}</x-k.badge>
                        @elseif (!$campaign->is_active)<x-k.badge tone="neutral">{{ translate('paused') }}</x-k.badge>
                        @else<x-k.badge tone="success">{{ translate('live') }}</x-k.badge>@endif
                    </h3>
                    <p class="k-note k-came__marks" data-k-tip="{{ $campaign->utm_source }} / {{ $campaign->utm_medium }} / {{ $campaign->utm_campaign }}">@foreach (array_unique([WordsOfTheVisits::of(dimension: 'source', key: $campaign->utm_source), WordsOfTheVisits::of(dimension: 'medium', key: $campaign->utm_medium)]) as $mark)<bdi>{{ $mark }}</bdi>@endforeach</p>
                    @if ($campaign->expires_at)<p class="k-note">{{ translate('expires_on') }}: {{ dateForItsReaders($campaign->expires_at, 'j F Y') }}</p>@endif
                    <span class="k-came__link">
                        <input type="text" readonly dir="ltr" value="{{ $item['short_url'] }}" aria-label="{{ translate('share_this') }}" data-k-copied="{{ translate('copied') }}">
                        <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-k-copy>{{ translate('copy') }}</button>
                    </span>
                    <details class="k-came__leads"><summary>{{ translate('where_the_link_leads') }}<x-k.icon name="chevron-down" :size="14" /></summary><code dir="ltr">{{ $item['tagged_url'] }}</code></details>
                </div>
                <ol class="k-came__way">
                    @foreach ([[translate('clicks'), $campaign->clicks, null], [translate('visits'), $campaign->sessions, $here['sessions']], [translate('orders'), $campaign->orders, $here['orders']]] as [$called, $count, $ofLate])
                        <li style="--k-share: {{ round(100 * $count / $widest, 2) }}%; --k-lately: {{ round(100 * min($ofLate ?? 0, $count) / max(1, $count), 1) }}%" @if ($ofLate !== null) data-k-tip="{{ $called }}: {{ number_format($count) }}" data-k-tip-note="{{ translate('of_it_in_the_chosen_days') }}: {{ number_format($ofLate) }}" @endif><span>{{ $called }}</span><b class="k-num">{{ number_format($count) }}</b><i aria-hidden="true"></i></li>
                    @endforeach
                    @if ($item['unconverted_clicks'] > 0)
                        <li class="k-came__lost">{{ translate('clicks_that_were_no_visit') }}: <span class="k-num">{{ number_format($item['unconverted_clicks']) }}</span> <button type="button" class="k-lines-of__other" data-k-tip="{{ translate('clicks_never_became_a_visit_link_previews_and_crawlers_usually_account_for_this') }}" aria-label="{{ translate('clicks_never_became_a_visit_link_previews_and_crawlers_usually_account_for_this') }}">?</button></li>
                    @endif
                </ol>
                <div class="k-came__took">
                    <span>{{ translate('what_came_back') }}</span>
                    @forelse (array_slice($took, 0, 3) as $written)<strong dir="ltr">{{ $written }}</strong>@empty<strong class="is-none">{{ translate('nothing_came_back_yet') }}</strong>@endforelse
                    @if (count($took) > 3)<button type="button" class="k-lines-of__other" data-k-tip="{{ translate('what_came_back') }}" data-k-tip-note="{{ implode("\n", $took) }}">{{ translate('and_others') }}: {{ count($took) - 3 }}</button>@endif
                    @if ($item['conversion_rate'] !== null)<small>{{ translate('conversion') }}: <bdi class="k-num">{{ percentInFigures(figure: $item['conversion_rate']) }}</bdi></small>@endif
                    @if ($item['app_clicks'] !== null)<small>{{ translate('opened_in_the_app') }}: <span class="k-num">{{ number_format($item['app_clicks']) }}</span></small>@endif
                </div>
                <form class="k-came__do" method="POST" action="{{ route('admin.analytics.campaign.toggle', ['id' => $campaign->id]) }}">
                    @csrf
                    <input type="hidden" name="active" value="{{ $campaign->is_active ? 0 : 1 }}">
                    <button type="submit" class="k-round k-round--small" aria-label="{{ $campaign->is_active ? translate('pause') : translate('resume') }}: {{ $campaign->name }}" data-k-tip="{{ $campaign->is_active ? translate('pause') : translate('resume') }}"><x-k.icon :name="$campaign->is_active ? 'pause' : 'play'" :size="16" /></button>
                </form>
            </article>
        @empty
            <div class="k-pane"><x-k.empty icon="link" :title="translate('no_campaign_link_yet')" :text="translate('build_one_above_every_visit_that_arrives_through_it_carries_its_tagging_so_the_orders_it_produced_can_be_counted')" /></div>
        @endforelse
        @includeWhen($data['campaigns'] !== [] && !$data['has_one_money'], 'admin-views.analytics.partials._as-far-as-events', ['always' => true])
        @if ($campaigns->isNotEmpty() && $campaigns->every(static fn (array $one): bool => $one['app_clicks'] === null))<p class="k-note">{{ translate('opened_in_the_app') }}: {{ translate('not_known') }}</p>@endif
        @if ($data['campaigns'] !== [])<p class="k-note">{{ translate('what_a_campaign_cost_is_not_kept_here_so_no_profit_is_told') }}</p>@unless ($data['has_one_money'])<p class="k-note">{{ translate('totals_of_different_currencies_are_not_added') }}</p>@endunless @endif
    </section>

    <div class="k-visits__two">
        @include('admin-views.analytics.sections._breakdown', ['breakdown' => $data['per_day'] ?? [], 'title' => translate('what_each_link_did_in_this_window'), 'label' => translate('campaign'), 'first' => 6, 'showRevenue' => false])
        <section @class(['k-pane k-on-the-phone', 'is-open' => $appLinks['configured'] && $appLinks['campaign_path_is_published'] && $appLinks['published_claims_an_app'] && $appLinks['files_are_current']])>
            <span class="k-on-the-phone__phone" aria-hidden="true"><x-k.icon name="link" :size="22" /></span>
            <div>
                <h2 class="k-title">{{ translate('on_a_phone_with_the_app') }}</h2>
                @if (!$appLinks['configured'])
                    <p>{{ translate('the_mobile_app_is_not_set_up_so_every_short_link_opens_the_browser') }}</p>
                    <a href="{{ $appLinks['setup_url'] }}">{{ translate('set_up_deep_links') }}</a>
                @elseif (!$appLinks['campaign_path_is_published'])
                    <p>{{ translate('the_app_is_set_up_but_short_links_are_not_on_its_published_path_list_so_they_open_the_browser') }}</p>
                    <a href="{{ $appLinks['setup_url'] }}">{{ translate('review_the_published_paths') }}</a>
                @elseif (!$appLinks['published_claims_an_app'])
                    <p>{{ translate('the_app_is_set_up_but_nothing_has_been_published_for_the_phone_to_read_so_no_link_opens_the_app_yet') }}</p>
                    <code dir="ltr">php artisan deeplinks:publish</code>
                @elseif (!$appLinks['files_are_current'])
                    <p>{{ translate('short_links_are_on_the_published_path_list_but_the_file_the_phone_reads_is_older_than_that_list') }}</p>
                    <code dir="ltr">php artisan deeplinks:publish</code>
                @else
                    <p>{{ translate('a_short_link_opens_the_app_when_it_is_installed_and_the_visit_is_still_counted_against_its_campaign') }}. {{ translate('an_install_that_follows_one_carries_the_campaign_into_the_store_so_it_is_attributed_too') }}</p>
                    <a href="{{ $appLinks['setup_url'] }}">{{ translate('deep_link_setup') }}</a>
                @endif
            </div>
        </section>
    </div>
@endif
