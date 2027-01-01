{{-- Whose lists are worked with, how each was read last, and how its needed places stand. --}}
@php($verdicts = ['full' => 'success', 'partial' => 'warning', 'stopped' => 'warning', 'failed' => 'danger', 'lists_nothing' => 'neutral', 'reading' => 'info'])
<section class="k-roads">
    @forelse ($scopes as $one)
        @php($run = $stands[$one->id]['run'])
        @php($figures = $stands[$one->id]['figures'])
        <header class="k-roads__book k-trees__book">
            <div>
                <h2>{{ $nameOfScope($one) }}</h2>
                <p><x-k.badge :tone="$one->environment === 'live' ? 'neutral' : 'info'">{{ translate('places_environment_' . ($one->environment === 'live' ? 'live' : 'test')) }}</x-k.badge>
                    @unless ($one->is_on)<x-k.badge>{{ translate('places_not_worked_with') }}</x-k.badge>@endunless
                    @if ($one->levelsListed() === [])<span>{{ translate('places_takes_names') }}</span>
                    @elseif ($run === null)<span>{{ translate('city_sync_never_run') }}</span>
                    @else<x-k.badge :tone="$verdicts[$run->verdict] ?? 'neutral'">{{ translate('city_sync_' . $run->verdict) }}</x-k.badge>
                        <span>{{ translate('places_distinct') }}: <b class="k-num">{{ $run->distinct_ids }}</b></span>
                        <span>{{ translate('places_declared') }}: <b class="k-num">{{ $run->expected_total ?? '—' }}</b></span>
                        <span>{{ translate('places_repeated') }}: <b class="k-num">{{ $run->repeated ?? 0 }}</b></span>
                        <span>{{ translate('places_pages') }}: <b class="k-num">{{ $run->pages }}</b></span>
                        <span>{{ ($run->finished_at ?? $run->heard_at)?->diffForHumans() }}</span>@endif</p>
                @if ($run?->reason)@php($why = strtok($run->reason, ' '))<p>{{ translate('reason') }}: {{ str_starts_with($why, 'list_') ? translate($why) : $run->reason }}</p>@endif
                <p>
                    <span>{{ translate('places_needed') }}: <b class="k-num">{{ $figures['needed'] }}</b></span>
                    <span>{{ translate('places_settled_by_itself') }}: <b class="k-num">{{ $figures['share_by_itself'] === null ? '—' : percentInFigures(figure: (string) $figures['share_by_itself']) }}</b></span>
                    @foreach (['by_a_person', 'open', 'held', 'conflict', 'not_served', 'coverage_unknown', 'orders'] as $figure)
                        <span>{{ translate('places_figure_' . $figure) }}: <b class="k-num">{{ $figures[$figure] }}</b></span>
                    @endforeach
                </p>
            </div>
            <div class="k-roads__say">
                @if ($one->is_on && $one->levelsListed() !== [])
                    <form method="POST" action="{{ route('admin.fulfillment-providers.places.read', [$one->id]) }}">@csrf<button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="refresh" :size="17" />{{ translate('places_read_the_list') }}</button></form>
                @endif
                <form method="POST" action="{{ route('admin.fulfillment-providers.places.close', [$one->id]) }}">@csrf<button class="k-btn k-btn--quiet" type="submit" data-k-sure="{{ asked(translate($one->is_on ? 'places_stop_working_sure' : 'places_work_again_sure')) }}">{{ translate($one->is_on ? 'places_stop_working' : 'places_work_with_it') }}</button></form>
            </div>
        </header>
    @empty
        @if ($offered->isEmpty())<x-k.empty scene="rings_link" :title="translate('places_no_carrier_has_a_list')" :text="translate('places_no_carrier_has_a_list_help')" />@endif
    @endforelse

    @if ($offered->isNotEmpty())
        <h2 class="k-title">{{ translate('places_could_be_worked_with') }}</h2>
        <p>{{ translate('places_could_be_worked_with_help') }}</p>
        <ul class="k-trees__list">
            @foreach ($offered as $one)
                <li><div><b>{{ $carrierName($one->carrier) }}</b> <small>@if (! in_array($accounts[$one->accountId]?->name, [null, $one->carrier, $carrierName($one->carrier)], true)){{ $accounts[$one->accountId]->name }} · @endif{{ $one->country }} · {{ translate('places_environment_' . ($one->environment === 'live' ? 'live' : 'test')) }}</small></div>
                    <form method="POST" action="{{ route('admin.fulfillment-providers.places.open') }}">@csrf
                        <input type="hidden" name="carrier" value="{{ $one->carrier }}"><input type="hidden" name="account_id" value="{{ $one->accountId }}"><input type="hidden" name="environment" value="{{ $one->environment }}"><input type="hidden" name="country" value="{{ $one->country }}">
                        <button class="k-btn k-btn--secondary" type="submit">{{ translate('places_work_with_it') }}</button></form></li>
            @endforeach
        </ul>
    @endif
</section>
