@extends('layouts.seller.app')

@section('title', translate('nav_control_tower'))

@php
    use App\Services\SellerCenter\Copy;
    use App\Services\SellerCenter\IssueAction;
    use App\Services\SellerCenter\Shell;

    $sections = collect($tower['sections'] ?? [])->reject(fn ($section, $key) => in_array($key, $hiddenSections, true));
    $autoResolved = $sections->get('recently_auto_resolved');

    /* The service names one matter in every section it belongs to; here it stands once, in the first of them, and matters of one kind stand under one name. */
    $told = [];
    $bands = collect(['critical_now' => ['cannot_wait_any_longer', 'is-first'], 'needs_action_today' => ['before_the_day_ends', 'is-today'], 'rest' => ['when_these_are_done', 'is-later']])
        ->map(function (array $band, string $key) use ($sections, &$told) {
            $of = $key === 'rest' ? $sections->except(['critical_now', 'needs_action_today', 'recently_auto_resolved']) : $sections->only([$key]);
            $issues = $of->flatMap(fn ($section) => $section['issues'] ?? [])->reject(function ($issue) use (&$told) {
                $isTold = isset($told[$issue['id']]);
                $told[$issue['id']] = true;

                return $isTold;
            })->sortBy(fn ($issue) => $issue['due_at'] === null ? PHP_INT_MAX : \Illuminate\Support\Carbon::parse($issue['due_at'])->getTimestamp())->values();

            return ['name' => $band[0], 'class' => $band[1], 'count' => $key === 'rest' ? $issues->count() : (int) ($sections[$key]['count'] ?? 0), 'kinds' => $issues->groupBy('title')];
        })->filter(fn (array $band): bool => $band['kinds']->isNotEmpty());

    $areaIcons = ['orders' => 'orders', 'shipping' => 'truck', 'inventory' => 'layers', 'catalog' => 'catalog', 'pricing' => 'tag', 'returns' => 'undo', 'finance' => 'bank', 'integrations' => 'plug'];
    $queueRows = $queue === null ? [] : [
        ['label' => translate('wait_to_be_packed_and_sent'), 'value' => $queue['awaiting_shipment'] ?? 0, 'href' => Shell::route('seller.orders.index', ['view' => 'ship_today'])],
        ['label' => translate('close_to_the_promised_hour'), 'value' => $queue['sla_at_risk'] ?? 0, 'href' => Shell::route('seller.orders.index', ['view' => 'sla_risk'])],
        ['label' => translate('returns_wait_for_your_answer'), 'value' => $queue['returns_to_answer'] ?? 0, 'href' => Shell::route('seller.returns.index') ?? Shell::page('vendor/refund/index/pending')],
        ['label' => translate('goods_gone_or_running_out'), 'value' => $queue['low_stock_products'] ?? 0, 'href' => Shell::route('seller.inventory.index', ['view' => 'low_stock'])],
    ];
    $shown = 4;
@endphp

@section('content')
    <div class="k-tower" data-k-tower>
        <x-k.page-header :title="translate('nav_control_tower')">
            <x-slot:actions>
                <span class="k-tower__asked">{{ translate('as_it_stood_at') }} {{ dateForItsReaders($checkedAt, 'g:i A') }}</span>
                <a class="k-round" href="{{ request()->fullUrl() }}" aria-label="{{ translate('refresh') }}" data-k-tip="{{ translate('refresh') }}"><x-k.icon name="refresh" :size="17" /></a>
            </x-slot:actions>
        </x-k.page-header>

        @if ($failed)
            <div class="k-tower__dark">
                <x-k.empty scene="candle_out" :title="translate('control_tower_could_not_load')" :text="translate('your_orders_and_your_stock_are_not_affected_this_page_only_gathers_them')">
                    <x-slot:action>
                        <x-k.button variant="primary" :href="url()->current()">{{ translate('retry') }}</x-k.button>
                        @if ($issuesUrl = Shell::route('seller.issues.index'))<x-k.button variant="secondary" :href="$issuesUrl">{{ translate('open_issue_center') }}</x-k.button>@endif
                    </x-slot:action>
                </x-k.empty>
            </div>
        @else
            <section class="k-lights" aria-label="{{ translate('system_health') }}">
                @foreach ($tower['health'] ?? [] as $domain => $state)
                    <button type="button" class="k-light is-{{ $state['state'] }}" data-k-light="{{ $domain }}" aria-pressed="false" @disabled($state['open'] === 0)>
                        <span class="k-light__glass"><x-k.icon :name="$areaIcons[$domain] ?? 'pulse'" :size="20" /></span>
                        <b>{{ translate($domain) }}</b>
                        <small>{{ $state['open'] === 0 ? translate('all_is_well') : translate('open_now') . ': ' . $state['open'] }}</small>
                    </button>
                @endforeach
            </section>

            @if ($queueRows = array_filter($queueRows, static fn (array $row): bool => $row['href'] !== null))
                <nav class="k-tower__queue" aria-label="{{ translate('todays_queue') }}">
                    @foreach ($queueRows as $row)
                        <a href="{{ $row['href'] }}" class="{{ $row['value'] > 0 ? '' : 'is-none' }}"><b class="k-num">{{ number_format($row['value']) }}</b><span>{{ $row['label'] }}</span></a>
                    @endforeach
                </nav>
            @endif

            @if ($bands->isEmpty() && ($autoResolved === null || ($autoResolved['count'] ?? 0) === 0))
                <x-k.empty scene="rings_link" :title="translate('nothing_needs_attention')" :text="Copy::line('nothing_needs_attention_body', ['time' => dateForItsReaders($checkedAt, 'g:i A')])">
                    <x-slot:action>
                        @if ($ordersUrl = Shell::route('seller.orders.index'))<x-k.button variant="primary" :href="$ordersUrl">{{ translate('open_order_queue') }}</x-k.button>@endif
                        @if ($historyUrl = Shell::route('seller.automation.history'))<x-k.button variant="secondary" :href="$historyUrl">{{ translate('nav_automation_history') }}</x-k.button>@endif
                    </x-slot:action>
                </x-k.empty>
            @endif

            @if ($bands->isNotEmpty())
                <div class="k-matter__scale">
                    <p><i></i>{{ translate('has_a_promised_hour') }}</p>
                    <p><i class="is-open"></i>{{ translate('no_promised_hour_shown_on_the_day_it_was_seen') }}</p>
                    <ol aria-hidden="true"><li style="--k-at: 26%">{{ translate('a_week_ago') }}</li><li style="--k-at: 46%">{{ translate('yesterday') }}</li><li style="--k-at: 80%" class="is-now">{{ translate('now') }}</li></ol>
                </div>
            @endif

            @foreach ($bands as $band)
                <section class="k-band {{ $band['class'] }}">
                    <h2><b class="k-num">{{ $band['count'] }}</b>{{ translate($band['name']) }}</h2>
                    <div class="k-band__kinds">
                        @foreach ($band['kinds'] as $title => $issues)
                            <details class="k-pane k-matter" data-k-of="{{ $issues->first()['category'] }}" @if ($loop->parent->first && $loop->first) open @endif>
                                <summary>
                                    <x-k.icon :name="$areaIcons[$issues->first()['category']] ?? 'alert'" :size="19" />
                                    <h3>{{ translate($title) }}</h3>
                                    @if ($issues->count() > 1)<span class="k-num">× {{ $issues->count() }}</span>@endif
                                    @include('seller-views.partials._beads')
                                    <span class="k-matter__oldest">@include('seller-views.partials._due', ['at' => $issues->pluck('due_at')->filter()->first(), 'withDay' => false])</span>
                                    <x-k.icon name="chevron-down" :size="18" class="k-matter__turn" />
                                </summary>
                                <ol>
                                    @foreach ($issues as $issue)
                                        @php
                                            $action = IssueAction::resolve($issue['action_key'] ?? null, $issue['action_params'] ?? []);
                                            $heading = translate($issue['title']);
                                            $hasWords = $issue['body'] && $issue['body'] !== $heading && $issue['body'] !== $issue['title'];
                                            /* The hours of a late order are counted beside it as they are now; the sentence that was written when it was seen says older ones. */
                                            $said = ($issue['due_at'] ?? null) !== null && $issue['entity_type'] === 'order' && $issue['entity_id'] ? translate('order') . ' ' . $issue['entity_id'] : (isset($subjects[$issue['id']], $issue['action_params']['order_id']) ? translate('order') . ' ' . $issue['action_params']['order_id'] . translate('list_comma') . $subjects[$issue['id']]['name'] : ($hasWords ? $issue['body'] : $heading));
                                            $detailUrl = Shell::route('seller.issues.show', $issue['id']);
                                        @endphp
                                        <li @if ($loop->index >= $shown) data-k-later hidden @endif>
                                            <div class="k-matter__said">
                                                <p>@if ($detailUrl)<a href="{{ $detailUrl }}">{{ $said }}</a>@else{{ $said }}@endif</p>
                                                <span class="k-matter__about">
                                                    @include('seller-views.partials._due', ['at' => $issue['due_at'] ?? null])
                                                    @if ($issue['affected_count'] > 1)<span>{{ translate('touches') }}: <b class="k-num">{{ number_format($issue['affected_count']) }}</b></span>@endif
                                                    @if (($issue['escalation_level'] ?? 0) > 0)<span class="k-matter__raised"><x-k.icon name="trend-up" :size="14" />{{ translate('was_raised_because_it_waited') }}</span>@endif
                                                    @if ($issue['first_detected_at'])<span>{{ translate('seen_first') }}: {{ dateForItsReaders(\Illuminate\Support\Carbon::parse($issue['first_detected_at']), 'j M, g:i A') }}</span>@endif
                                                    @if ($issue['impact_score'])<span data-k-tip="{{ translate('of_a_hundred_measured_against_your_own_shop') }}">{{ translate('impact') }}: <b class="k-num">{{ $issue['impact_score'] }}</b></span>@endif
                                                </span>
                                            </div>
                                            @if ($action['href'])<a class="k-btn k-btn--secondary k-btn--sm" href="{{ $action['href'] }}">{{ $action['label'] }}</a>@elseif ($detailUrl)<a class="k-btn k-btn--ghost k-btn--sm" href="{{ $detailUrl }}">{{ translate('details') }}</a>@endif
                                        </li>
                                    @endforeach
                                </ol>
                                @if ($issues->count() > $shown)<button type="button" class="k-matter__more" data-k-more>{{ Copy::line('show_the_other_n', ['count' => $issues->count() - $shown]) }}</button>@endif
                            </details>
                        @endforeach
                    </div>
                </section>
            @endforeach

            @if ($autoResolved && ($autoResolved['count'] ?? 0) > 0)
                <section class="k-band is-closed">
                    <h2><b class="k-num">{{ $autoResolved['count'] }}</b>{{ translate('closed_in_the_last_seven_days') }}</h2>
                    <ul class="k-closed">
                        @foreach ($autoResolved['issues'] as $issue)
                            <li data-k-of="{{ $issue['category'] }}">
                                <x-k.icon name="check-circle" :size="18" />
                                <span>@if ($trailUrl = Shell::route('seller.issues.show', $issue['id']))<a href="{{ $trailUrl }}">{{ translate($issue['title']) }}</a>@else{{ translate($issue['title']) }}@endif
                                    @if ($issue['resolution_type'])<small>{{ translate($issue['resolution_type'] === 'auto' ? 'resolved_automatically' : $issue['resolution_type']) }}</small>@endif</span>
                                @if ($issue['resolved_at'])<time>{{ dateForItsReaders(\Illuminate\Support\Carbon::parse($issue['resolved_at']), 'j M, g:i A') }}</time>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endif

        @if ($hiddenSections !== [])<p class="k-tower__hidden"><x-k.icon name="lock" :size="16" />{{ Copy::line('n_sections_hidden_by_your_role', ['count' => count($hiddenSections)]) }}</p>@endif
    </div>
@endsection
