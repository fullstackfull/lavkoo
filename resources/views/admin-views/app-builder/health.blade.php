@extends('layouts.admin.app')

@section('title', translate('experience_health'))

@section('content')
    @php
        $shapes = app(\App\Services\Theme\SectionRegistry::class)->types();
        $serverLacks = count(array_filter($infra, static fn (array $check): bool => !$check['ok']));
        $nameOf = static fn (?string $type): string => translate($shapes[$type]['label'] ?? 'section');
    @endphp
    <div class="content container-fluid k-studio">
        @include('admin-views.app-builder._nav', ['current' => 'health', 'title' => translate('experience_health'), 'subtitle' => translate('everything_on_this_page_is_an_evaluation_of_the_live_configuration_nothing_here_changes_anything')])

        {{-- Detection only (§58): every row names what to open, none rewrites anything. The line runs even while nothing is wrong, and stumbles once for each finding. --}}
        <section class="k-beat {{ $findings === [] && $serverLacks === 0 ? '' : 'is-ill' }}" aria-label="{{ translate('findings') }}">
            <svg class="k-beat__line" viewBox="0 0 600 60" preserveAspectRatio="none" aria-hidden="true"><path d="{{ 'M0 30' . collect(range(0, 5))->map(static fn (int $beat): string => $beat < count($findings) + $serverLacks ? 'h42l8 -26l14 50l10 -38l8 14h18' : 'h40q6 -9 12 0h8l3 -11l5 20l4 -9h28')->implode('') }}" /></svg>
            <h2>
                @if ($findings !== []){{ translate('findings') }}: <span class="k-num">{{ count($findings) }}</span>
                @else{{ translate($serverLacks === 0 ? 'nothing_is_quietly_wrong' : 'the_design_is_sound_and_the_server_needs_attention') }}@endif
            </h2>
            @forelse ($findings as $finding)
                @if ($loop->first)<ul class="k-beat__found">@endif
                <li class="is-{{ $finding['severity'] }}">
                    <span>{{ $finding['severity'] === 'critical' ? translate('critical') : ($finding['severity'] === 'warning' ? translate('warning') : translate('info')) }}</span>
                    <div>
                        <strong>{{ translate($finding['label']) }}</strong>
                        @if (!empty($finding['detail']))<bdi dir="ltr">{{ $finding['detail'] }}</bdi>@endif
                    </div>
                </li>
                @if ($loop->last)</ul>@endif
            @empty
                @if ($serverLacks === 0)<p>{{ translate('every_check_passed') }}</p>@endif
            @endforelse
            @if ($serverLacks > 0)<a class="k-beat__to" href="#ab-server">{{ translate('what_the_server_lacks') }}: <span class="k-num">{{ $serverLacks }}</span> <x-k.icon name="chevron-down" :size="16" /></a>@endif
        </section>

        {{-- The decision trace (§60) as the page itself: its sections, what a kind of shopper is not shown, and the campaigns where they stand today. --}}
        <section class="k-looking" aria-labelledby="ab-dressing">
            <div class="k-looking__said">
                <h2 class="k-title" id="ab-dressing">{{ translate('what_is_dressing_the_home_page') }}</h2>
                @if ($at)<p class="k-looking__at"><x-k.icon name="clock" :size="16" /> <span dir="ltr" class="k-num">{{ $at->format('Y-m-d H:i') }}</span></p>@endif

                {{-- Time-travel (§61): evaluate the same windows as of another moment. --}}
                <form method="get" class="k-looking__ask">
                    <label for="ab-at">{{ translate('preview_as_of') }}</label>
                    <span class="k-joined">
                        <span class="k-day"><b class="k-day__said">{{ translate('choose_a_day_and_an_hour') }}</b><x-k.icon name="calendar" :size="16" /><input type="datetime-local" id="ab-at" name="at" value="{{ $at?->format('Y-m-d\TH:i') }}"></span>
                        <button type="submit" class="k-btn k-btn--secondary">{{ translate('evaluate') }}</button>
                    </span>
                    @if ($at)<a href="{{ route('admin.app-builder.health') }}" class="k-btn k-btn--ghost k-btn--sm">{{ translate('back_to_now') }}</a>@endif
                </form>

                {{-- §62: a synthetic viewer carrying one segment — never a real customer. --}}
                <form method="get" class="k-looking__ask">
                    <label for="ab-segment">{{ translate('preview_as_a_kind_of_shopper') }}</label>
                    <span class="k-joined">
                        <select name="as_segment" id="ab-segment" aria-label="{{ translate('choose_a_segment') }}" class="k-select">
                            <option value="">{{ translate('choose_a_segment') }}</option>
                            @foreach ($segments as $key => $name)
                                <option value="{{ $key }}" @selected($asSegment === $key)>{{ $name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="k-btn k-btn--secondary">{{ translate('evaluate') }}</button>
                    </span>
                    @if ($segmentPreview === null)<small>{{ translate('pick_a_segment_to_see_exactly_which_home_sections_that_shopper_gets_and_why') }}</small>@endif
                </form>
            </div>

            <div class="k-looking__glass" aria-hidden="true">
                <div class="k-phone"><div class="k-phone__screen"><div class="k-pagephone__drawn">
                    @foreach ($homePage as $part)
                        <span class="{{ $part['shown'] ? '' : 'is-away' }} {{ $part['campaign'] ? 'is-campaign' : '' }}"><x-k.shape :kind="$part['type']" :of="$shapes[$part['type']]['preview'] ?? 'block'" /></span>
                    @endforeach
                </div></div></div>
            </div>

            <div class="k-looking__found">
                <h3>{{ translate('campaign_overrides') }}</h3>
                <ul class="k-dressing">
                    @forelse ($overrides as $override)
                        <li><i aria-hidden="true"></i><div><strong dir="auto">{{ $campaignNames[$override['campaign_id']] ?? ('#' . $override['campaign_id']) }}</strong><span>{{ match ($override['slot']) {
                            'hero' => translate('place_on_the_page_hero'), 'top' => translate('place_on_the_page_top'), 'middle' => translate('place_on_the_page_middle'), default => translate('place_on_the_page_bottom'),
                        } }}: {{ $nameOf($override['section']['type'] ?? null) }}</span></div></li>
                    @empty
                        <li class="is-none">{{ translate('no_campaign_is_dressing_the_page') }}</li>
                    @endforelse
                </ul>
                <h3>{{ translate('running_experiments') }}</h3>
                @forelse ($experiments as $experiment)
                    <div class="k-weights">
                        <strong dir="auto">{{ $experiment->name }}</strong>
                        <span class="k-weights__bar" aria-hidden="true">@foreach ($experiment->variantRows() as $variant)<i style="--of: {{ (int) ($variant['weight'] ?? 0) }}"></i>@endforeach</span>
                        <small>@foreach ($experiment->variantRows() as $variant)<bdi dir="ltr">{{ $variant['key'] ?? '?' }} {{ $variant['weight'] ?? 0 }}%</bdi> @endforeach</small>
                    </div>
                @empty
                    <p class="k-dressing__none">{{ translate('no_experiment_is_running') }}</p>
                @endforelse
                @if ($segmentPreview !== null)
                    <h3>{{ translate('home_sections_for') }} <bdi>{{ $segments[$asSegment] ?? $asSegment }}</bdi></h3>
                    <ol class="k-shownto">
                        @foreach ($segmentPreview as $row)
                            <li class="{{ $row['shown'] ? '' : 'is-away' }}">
                                <x-k.icon :name="$row['shown'] ? 'eye' : 'eye-off'" :size="16" />
                                <span>{{ $nameOf(str($row['label'])->before(' ')->toString()) }}</span>
                                <b class="visually-hidden">{{ translate($row['shown'] ? 'shown' : 'hidden') }}</b>
                                @if (!$row['shown'] && $row['reason'])<small>{{ translate('because_' . $row['reason']) }}</small>@endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>
        </section>

        <section class="k-under" id="ab-server">
            <h2 class="k-title">{{ translate('server_readiness') }}</h2>
            @include('admin-views.app-builder._readiness', ['checks' => $infra])
        </section>
    </div>
@endsection
