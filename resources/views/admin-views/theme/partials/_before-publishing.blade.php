@use('App\Services\Theme\PublishValidator')
@php
    [$demoPictures, $otherWarnings] = collect($findings['warnings'])->partition(static fn (array $finding): bool => $finding['reason_key'] === PublishValidator::SHOWS_DEMO_PICTURES);
    $isReady = $findings['blocking'] === [];
@endphp
{{-- What stands between the draft and the customers, and beside it the one thing that brings it to them. --}}
<section class="k-going" aria-label="{{ translate('publish_draft') }}">
    <div class="k-going__check">
        <h2 class="k-going__title">{{ translate($isReady ? 'the_draft_can_go_to_your_customers' : 'this_draft_cannot_be_published_yet') }}</h2>
        @if ($report && $report['sections'] > 0)
            <span class="k-going__app {{ empty($report['withheld']) ? '' : 'is-short' }}"
                  title="{{ empty($report['withheld'])
                      ? translate('every_section_of_this_draft_renders_in_the_mobile_app')
                      : translate('sections_the_app_cannot_show') . ': ' . sideBySide(collect($report['withheld'])->map(fn ($gap) => translate($gap['label']) . ($gap['count'] > 1 ? ' ×' . $gap['count'] : ''))->all()) }}">
                {{ translate('App') }} {{ $report['app_supported'] }}/{{ $report['sections'] }}
            </span>
        @endif
        {{-- Said here, where there is width to say it, and before the publish button rather than after the live site shows it. --}}
        @if ($findings['blocking'])
            <ul class="k-going__list k-going__list--stop">
                @foreach ($findings['blocking'] as $finding)
                    <li>
                        <strong>{{ translate($finding['label']) }}</strong>
                        @if ($finding['page'] !== 'home')<span>({{ translateIfKnown($finding['page']) }})</span>@endif
                        <span>{{ translate($finding['reason_key']) }}. {{ translate($finding['fix_key']) }}.</span>
                    </li>
                @endforeach
            </ul>
        @endif
        @include('admin-views.theme.partials._demo-pictures', ['class' => 'k-going__demo', 'shown' => $demoPictures->all()])
        @if ($otherWarnings->isNotEmpty())
            <details class="k-going__more">
                <summary>{{ translate('worth_knowing_before_you_publish') }}: <span class="k-num">{{ $otherWarnings->groupBy(fn (array $finding) => $finding['label'] . '|' . $finding['reason_key'])->count() }}</span></summary>
                <ul class="k-going__list">
                    @foreach ($otherWarnings->groupBy(fn (array $finding) => $finding['label'] . '|' . $finding['reason_key']) as $alike)
                        <li>@if ($alike[0]['label'] !== 'home'){{ translate($alike[0]['label']) }} — @endif{{ translate($alike[0]['reason_key']) }}{{ count($alike) > 1 ? ' ×' . count($alike) : '' }}.</li>
                    @endforeach
                </ul>
            </details>
        @endif
        <p class="k-going__safe"><x-k.icon name="history" :size="16" /> {{ translate('publishing_a_draft_keeps_the_version_before_it_so_you_can_always_restore_it') }}</p>
    </div>

    <div class="k-pane k-going__do {{ $isReady ? '' : 'is-out' }}">
        @if ($findings['blocking'])
            <x-k.scene name="candle_out" :height="104" />
            <p class="k-going__why">{{ translate('fix_the_sections_listed_beside_this_theme_first') }}</p>
            <a class="k-btn k-btn--primary k-btn--lg k-btn--block" href="{{ route('admin.theme.builder.index', ['version' => $latestDraft->id]) }}">{{ translate('open_in_the_studio') }}</a>
            <button type="button" class="k-btn k-btn--secondary k-btn--block" disabled
                    title="{{ translate('fix_the_sections_listed_beside_this_theme_first') }}">{{ translate('publish_draft') }}</button>
        @else
            <form action="{{ route('admin.theme.version.publish') }}" method="post" class="k-going__now"
                  onsubmit="return confirm('{{ !empty($report['withheld'])
                      ? asked(translate('publish_this_draft')) . ' ' . strtr(translate('the_app_will_not_show_:sections'), [':sections' => countOf(of: 'section', count: count($report['withheld']))])
                      : asked(translate('publish_this_draft')) }}')">
                @csrf
                <input type="hidden" name="version_id" value="{{ $latestDraft->id }}">
                {{-- The sentence that makes a rollback three months from now a choice rather than a guess between two version numbers. --}}
                <x-k.field :label="translate('what_changed_optional')" for="change-note-{{ $latestDraft->id }}">
                    <input type="text" name="change_note" id="change-note-{{ $latestDraft->id }}" maxlength="300" class="k-input" placeholder="{{ translate('for_example_the_ramadan_home_page') }}">
                </x-k.field>
                {{-- F-02: a shop puts a redesign on its website first and lets its apps take it when their release goes out, so a publish says which surface it is for. Offered only
                     while `gcc.theme.publish_per_channel` is on; with it off a publish is for both. --}}
                @include('admin-views.theme.partials._publish-channel', ['fieldClass' => 'k-select'])
                @include('admin-views.theme.partials._show-to-customers')
                <button type="submit" class="k-btn k-btn--primary k-btn--lg k-btn--block">{{ translate('publish_draft') }}</button>
            </form>

            {{-- Or at a chosen hour, with nobody at a keyboard for it. The same check runs again when it fires: hours pass, and a section that was fine when the time was set can be
                 broken by the time it arrives. --}}
            @if ($latestDraft->isScheduled())
                <form action="{{ route('admin.theme.version.schedule') }}" method="post" class="k-going__later">
                    @csrf
                    <input type="hidden" name="version_id" value="{{ $latestDraft->id }}">
                    <input type="hidden" name="cancel" value="1">
                    <p class="k-going__when"><x-k.icon name="clock" :size="17" /> <span dir="auto">{{ dateForItsReaders(date: $clock->onTheMarketsClock($theme, $latestDraft->publish_at), format: 'l j M Y, H:i') }}</span></p>
                    <button type="submit" class="k-btn k-btn--secondary k-btn--block">{{ translate('cancel_scheduled_publish') }}</button>
                </form>
            @elseif ($schedulerOk)
                <form action="{{ route('admin.theme.version.schedule') }}" method="post" class="k-going__later">
                    @csrf
                    <input type="hidden" name="version_id" value="{{ $latestDraft->id }}">
                    <x-k.field :label="translate('or_at_a_time_you_choose')" for="publish-at-{{ $latestDraft->id }}" :hint="$clock->labelOf($theme)">
                        <span class="k-day"><b class="k-day__said">{{ translate('choose_a_day_and_an_hour') }}</b><x-k.icon name="calendar" :size="16" /><input type="datetime-local" name="publish_at" id="publish-at-{{ $latestDraft->id }}"></span>
                    </x-k.field>
                    @include('admin-views.theme.partials._publish-channel', ['fieldClass' => 'k-select'])
                    <button type="submit" class="k-btn k-btn--secondary k-btn--block">{{ translate('publish_later') }}</button>
                </form>
            @else
                <p class="k-going__why">{{ translate('scheduled_publishing_needs_the_server_cron_to_be_running') }}</p>
            @endif
        @endif
    </div>
</section>
