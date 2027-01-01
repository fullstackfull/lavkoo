{{-- Our places at one side and the carrier's at the other, each with its tree and its search. A place of ours is chosen first, and then decided about. --}}
@php
    $tone = ['approved' => 'success', 'not_served' => 'info', 'held' => 'danger', 'pending' => 'warning', 'rejected' => 'neutral', 'retired' => 'neutral'];
    $keep = array_filter(request()->only(['ours', 'under', 'place', 'theirs', 'their_under']), is_string(...));
    $decide = route('admin.fulfillment-providers.places.decide', [$scope->id]);
    $about = $chosen;
    $sure = $about === null ? '' : translate('places_this_counts_for') . ': ' . sideBySide([$nameOfScope($scope), $nameOfEnvironment($scope->environment)]) . '. ' . translate('places_for_every_order_there') . ' ' . translate('city_orders_waiting') . ': ' . $about['orders'];
@endphp

@if ($about !== null)
    @php($place = $about['place'])
    @php($standing = $about['standing'])
    <section class="k-roads" id="decide">
        <article class="k-roads__city">
            <div>
                <h3>{{ $place->names['ar'] ?? $place->name }} / <bdi dir="ltr">{{ $place->names['en'] ?? $place->name }}</bdi></h3>
                <p>{{ implode(' / ', array_column($place->path, 'name')) }} <span class="k-num">#{{ $place->id }}</span></p>
                @if ($about['names'] !== [])<p>{{ translate('places_other_names') }}: {{ implode('، ', $about['names']) }}</p>@endif
                <p>@if ($standing)<x-k.badge :tone="$tone[$standing->status->value]">{{ translate('mapping_status_' . $standing->status->value) }}</x-k.badge>
                    <span>{{ translate($standing->method === \App\Services\Geography\Matching\AutomaticLinks::METHOD ? 'city_method_auto_unique' : 'city_method_manual') }}</span>@if ($standing->rule_name)<span>{{ translate('place_rule_' . $standing->rule_name) }}</span>@endif<span>{{ $standing->approved_at?->diffForHumans() }}</span>
                @elseif ($about['held'])<x-k.badge tone="danger">{{ translate('place_held_' . $about['held']->held_reason) }}</x-k.badge>
                @else<x-k.badge tone="warning">{{ translate('places_not_linked_yet') }}</x-k.badge>@endif
                @if ($about['orders'] > 0)<x-k.badge tone="danger">{{ translate('city_orders_waiting') }}: {{ $about['orders'] }}</x-k.badge>@endif</p>
                <p><b>{{ $sure }}</b></p>
                <p>{{ translate('places_a_decision_sends_no_parcel') }}</p>
                @if ($about['canBeUndone'])
                    <form method="POST" action="{{ $decide }}">@csrf
                        <input type="hidden" name="decision" value="undo"><input type="hidden" name="place_id" value="{{ $place->id }}"><input type="hidden" name="mark" value="{{ $about['mark'] }}">
                        <button class="k-btn k-btn--quiet" type="submit" data-k-sure="{{ asked(translate('places_undo_sure')) }}"><x-k.icon name="refresh" :size="16" />{{ translate('places_undo') }}</button>
                    </form>
                @endif
                @if ($standing?->status?->value !== 'not_served')
                    <form method="POST" action="{{ $decide }}">@csrf
                        <input type="hidden" name="decision" value="not_served"><input type="hidden" name="place_id" value="{{ $place->id }}"><input type="hidden" name="mark" value="{{ $about['mark'] }}">@if ($standing)<input type="hidden" name="replaces" value="1">@endif
                        <button class="k-btn k-btn--quiet" type="submit" data-k-sure="{{ asked(translate('places_not_served_sure') . ' ' . $sure) }}"><x-k.icon name="close" :size="16" />{{ translate('places_not_served') }}</button>
                    </form>
                @endif
                <form method="POST" action="{{ $decide }}">@csrf
                    <input type="hidden" name="decision" value="name"><input type="hidden" name="place_id" value="{{ $place->id }}">
                    <label for="other-name">{{ translate('places_add_other_name') }}</label>
                    <input class="form-control" id="other-name" name="name" maxlength="191" required>
                    <button class="k-btn k-btn--quiet" type="submit"><x-k.icon name="plus" :size="16" />{{ translate('places_keep_the_name') }}</button>
                </form>
            </div>
            @php($shown = collect($about['suggestions'])->map(static fn ($one): array => ['row' => $one->row, 'reasons' => $one->reasons()])->concat($about['links']->map(static fn ($link) => $about['rows']->get((string) $link->external_city_id))->filter()->map(static fn ($row): array => ['row' => $row, 'reasons' => []]))->unique(static fn (array $one): string => (string) $one['row']->external_id))
            @if ($shown->isEmpty())
                <p class="k-roads__none">{{ translate('place_question_missing_help') }}</p>
            @else
                <ul>
                    @foreach ($shown as $one)
                        @php($link = $about['links']->firstWhere('external_city_id', (string) $one['row']->external_id))
                        <li @class(['is-tied' => $link?->isApproved(), 'is-over' => $link?->status?->value === 'rejected'])>
                            <i class="k-match__thread" aria-hidden="true"></i>
                            @include('admin-views.fulfillment.places._their-place', $one)
                            @include('admin-views.fulfillment.places._say', ['row' => $one['row'], 'link' => $link])
                        </li>
                    @endforeach
                </ul>
            @endif
        </article>
    </section>
@endif

<div class="k-trees">
    <section aria-labelledby="ours-name">
        <h2 class="k-title" id="ours-name">{{ translate('places_ours') }}</h2>
        <form method="GET" action="{{ $here('matching') }}" class="k-parcels__find">
            <input type="hidden" name="scope" value="{{ $scope->id }}">
            @foreach (\Illuminate\Support\Arr::except($keep, ['ours']) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <input class="form-control" type="search" name="ours" value="{{ $keep['ours'] ?? '' }}" placeholder="{{ translate('write_the_name_of_the_city') }}" aria-label="{{ translate('city_search_our_cities') }}">
            <button class="k-round" type="submit" aria-label="{{ translate('search') }}"><x-k.icon name="search" :size="18" /></button>
        </form>
        <p class="k-trees__way"><a href="{{ $here('matching', \Illuminate\Support\Arr::except($keep, ['under', 'ours'])) }}">{{ $scope->country }}</a>@if ($aboveOurs) / {{ $aboveOurs->name }}@endif</p>
        <ul class="k-trees__list">
            @forelse ($ours->places as $one)
                <li @class(['is-chosen' => $about !== null && $about['place']->id === $one->id])>
                    <a href="{{ $here('matching', ['place' => $one->id] + \Illuminate\Support\Arr::except($keep, ['theirs', 'their_under'])) }}"><b>{{ $one->names['ar'] ?? $one->name }}</b> <bdi dir="ltr">{{ $one->names['en'] ?? '' }}</bdi></a>
                    @if (isset($states[$one->id]))<x-k.badge :tone="$tone[$states[$one->id]]">{{ translate('mapping_status_' . $states[$one->id]) }}</x-k.badge>@endif
                    @if ($one->hasChildren)<a class="k-round" href="{{ $here('matching', ['under' => $one->id] + \Illuminate\Support\Arr::except($keep, ['ours', 'place'])) }}" aria-label="{{ translate('places_open_what_is_under_it') }}: {{ $one->name }}"><x-k.icon name="chevron-end" :directional="true" :size="16" /></a>@endif
                </li>
            @empty
                <li>{{ translate('nothing_by_this_name') }}</li>
            @endforelse
        </ul>
        @if ($ours->next)<a class="k-btn k-btn--quiet" href="{{ $here('matching', $keep + ['ours_after' => $ours->next]) }}">{{ translate('places_more') }}</a>@endif
    </section>

    <section aria-labelledby="theirs-name">
        <h2 class="k-title" id="theirs-name">{{ translate('places_theirs') }}: {{ $carrierName($scope->carrier) }}</h2>
        <form method="GET" action="{{ $here('matching') }}" class="k-parcels__find">
            <input type="hidden" name="scope" value="{{ $scope->id }}">
            @foreach (\Illuminate\Support\Arr::except($keep, ['theirs', 'their_under']) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <input class="form-control" type="search" name="theirs" value="{{ $keep['theirs'] ?? '' }}" placeholder="{{ translate('places_its_name_or_its_number') }}" aria-label="{{ translate('places_search_theirs') }}">
            <button class="k-round" type="submit" aria-label="{{ translate('search') }}"><x-k.icon name="search" :size="18" /></button>
        </form>
        <p class="k-trees__way"><a href="{{ $here('matching', \Illuminate\Support\Arr::except($keep, ['theirs', 'their_under'])) }}">{{ translate('places_all_of_theirs') }}</a>@if (! empty($keep['their_under'])) / {{ $aboveTheirs?->name_ar ?: ($aboveTheirs?->name_en ?? $keep['their_under']) }}@endif</p>
        <ul class="k-trees__list">
            @forelse ($theirs as $row)
                <li>
                    <div><b>{{ $row->name_ar ?: $row->name_en }}</b> <bdi dir="ltr">{{ $row->name_ar ? $row->name_en : '' }}</bdi> <small><span class="k-num">{{ $row->external_ref ?? ($row->scope_id ? '' : $row->external_id) }}</span> {{ $row->region_name_ar ?: $row->region_name_en }}</small></div>
                    @if ($about !== null && ($row->level ?? 'city') === $about['place']->level)
                        @include('admin-views.fulfillment.places._say', ['row' => $row, 'link' => $about['links']->firstWhere('external_city_id', (string) $row->external_id)])
                    @elseif (($row->level ?? 'city') !== 'city')
                        <a class="k-round" href="{{ $here('matching', ['their_under' => $row->external_ref] + \Illuminate\Support\Arr::except($keep, ['theirs'])) }}" aria-label="{{ translate('places_open_what_is_under_it') }}: {{ $row->name_ar ?: $row->name_en }}"><x-k.icon name="chevron-end" :directional="true" :size="16" /></a>
                    @endif
                </li>
            @empty
                <li>{{ translate('nothing_by_this_name') }}</li>
            @endforelse
        </ul>
        @if ($theirsNext)<a class="k-btn k-btn--quiet" href="{{ $here('matching', $keep + ['theirs_after' => $theirsNext]) }}">{{ translate('places_more') }}</a>@endif
    </section>
</div>
