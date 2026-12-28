@extends('layouts.admin.app')

@use('App\Services\Address\LegacyBackfill')

@section('title', translate('address_legacy_title'))

@section('content')
    @php
        $matchTone = ['matched' => 'success', 'unconfirmed' => 'warning', 'ambiguous' => 'warning', 'conflict' => 'danger', 'none' => 'neutral'];
        $regionLabels = $regions->mapWithKeys(static fn ($region): array => [$region->id => $region->name_ar . ' / ' . $region->name_en])->all();
    @endphp
    <x-k.area name="markets" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('address_legacy_title')" :subtitle="translate('address_legacy_subtitle')" />
        @include('admin-views.address.partials._tabs', ['active' => 'legacy'])

        @if ($plan === null)
            <p class="k-toward__note"><x-k.icon name="info" :size="17" />{{ translate('address_legacy_not_counted') }}</p>
        @elseif ($plan['rows']['matched'] > 0)
            <form class="k-surely" method="POST" action="{{ route('admin.address-system.legacy.apply') }}"
                  onsubmit="return confirm(@js(translate('address_apply_matches_confirm')))">@csrf
                <x-k.scene name="receipt" :height="78" />
                <b class="k-num">{{ number_format($plan['rows']['matched']) }}</b>
                <p><strong>{{ translate('address_match_matched') }}</strong><span>{{ translate('address_apply_matches_help') }}</span></p>
                <x-k.button type="submit" variant="primary">{{ translate('address_apply_matches') }}</x-k.button>
            </form>
        @endif

        <div class="k-post" @if ($groups->isNotEmpty()) data-k-regions="{{ json_encode($regionLabels, JSON_UNESCAPED_UNICODE) }}" @endif>
            <aside class="k-post__pile">
                <form method="GET" action="{{ route('admin.address-system.legacy.index') }}" class="k-post__find" role="search">
                    <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="{{ translate('address_legacy_search') }}" aria-label="{{ translate('address_legacy_search') }}">
                    <button type="submit" aria-label="{{ translate('search') }}"><x-k.icon name="search" :size="19" /></button>
                </form>
                @if ($groups->isNotEmpty())
                    <nav data-k-street aria-label="{{ translate('address_legacy_typed_city') }}">
                        @foreach ($groups as $group)
                            <a href="#typed-{{ $loop->iteration }}" data-k-gate="{{ $loop->iteration }}" @class(['is-chosen' => $loop->first])>
                                <i class="is-{{ $group->match->status->value }}" aria-hidden="true"></i><b dir="auto">{{ $group->sample() }}</b><span class="k-num">{{ number_format($group->rows) }}</span>
                            </a>
                        @endforeach
                    </nav>
                    @if ($groups->hasPages())<footer class="k-atlas__pages">{{ $groups->links() }}</footer>@endif
                @endif
                @if ($plan !== null)
                    <x-k.facts lines class="k-post__sum">
                        @foreach (LegacyBackfill::STATUSES as $status)
                            @if ($status !== 'matched' && $plan['rows'][$status] > 0)<div><dt>{{ translate('address_match_' . $status) }}</dt><dd class="k-num">{{ number_format($plan['rows'][$status]) }}</dd></div>@endif
                        @endforeach
                    </x-k.facts>
                @endif
                @if ($blankRows > 0)<p class="k-post__blank">{{ translate('address_legacy_blank_rows') }}: {{ number_format($blankRows) }}</p>@endif
            </aside>

            <div class="k-post__desk">
                @forelse ($groups as $group)
                    @php
                        $match = $group->match;
                        $status = $match->status->value;
                        $otherSpellings = array_slice($group->spellings(), 1, 3, true);
                    @endphp
                    <article @class(['k-inside', 'k-oldletter', 'is-shown' => $loop->first]) id="typed-{{ $loop->iteration }}">
                        <header class="k-oldletter__face">
                            <i class="k-oldletter__stamp" aria-hidden="true"><x-k.icon name="pin" :size="26" /></i>
                            <small>{{ translate('address_legacy_typed_city') }}</small>
                            <h2 dir="auto">{{ $group->sample() }}</h2>
                            <p>{{ translate('address_legacy_addresses') }}: <span class="k-num">{{ number_format($group->rows) }}</span></p>
                            @if ($otherSpellings !== [])
                                <ul aria-label="{{ translate('other_spellings') }}">@foreach ($otherSpellings as $spelling => $count)<li><bdi>{{ $spelling }}</bdi> <span class="k-num">({{ $count }})</span></li>@endforeach</ul>
                            @endif
                            @if ($group->states() !== [])
                                <p>{{ translate('address_legacy_states') }}: @foreach ($group->states() as $state => $count)<span class="k-oldletter__state"><bdi>{{ $state }}</bdi> <span class="k-num">({{ $count }})</span></span>@endforeach</p>
                            @endif
                            <x-k.badge :tone="$matchTone[$status]">{{ translate('address_match_' . $status) }}</x-k.badge>
                        </header>

                        <div class="k-oldletter__to">
                            <h3>{{ translate('address_legacy_decide') }}</h3>
                            @if ($status === 'matched' && $match->city === null)
                                <p>{{ translate('address_legacy_several_cities_note') }}</p>
                            @else
                                @foreach ($match->candidates as $candidate)
                                    @php($usable = $candidate->is_active && $candidate->region?->is_active)
                                    <form method="POST" action="{{ route('admin.address-system.legacy.confirm') }}" class="k-oldletter__city"
                                          onsubmit="return confirm(@js(translate('address_legacy_confirm_prompt')))">@csrf
                                        <input type="hidden" name="text" value="{{ $group->sample() }}">
                                        <input type="hidden" name="city_id" value="{{ $candidate->id }}">
                                        <x-k.icon name="arch" :size="30" />
                                        <p><b><bdi>{{ $candidate->name_ar }}</bdi> / <bdi>{{ $candidate->name_en }}</bdi></b><small><bdi>{{ $candidate->region?->name_ar }}</bdi> <span class="k-num" dir="ltr">#{{ $candidate->id }}</span></small></p>
                                        @unless ($usable)<x-k.badge tone="warning">{{ translate('address_candidate_switched_off') }}</x-k.badge>@endunless
                                        <button class="k-btn k-btn--primary" type="submit" @disabled(! $usable)>{{ translate('address_legacy_use_city') }}</button>
                                    </form>
                                @endforeach
                            @endif

                            <form method="POST" action="{{ route('admin.address-system.legacy.confirm') }}" class="k-oldletter__seek" data-city-picker onsubmit="return confirm(@js(translate('address_legacy_confirm_prompt')))"
                                  data-url="{{ route('address.cities') }}" data-empty="{{ translate('address_no_cities_found') }}" data-error="{{ translate('address_city_load_failed') }}">@csrf
                                <input type="hidden" name="text" value="{{ $group->sample() }}">
                                <input type="hidden" name="city_id" value="" data-picker-city>
                                <x-k.field :label="translate('address_legacy_choose_city')" :for="'seek-' . $loop->iteration">
                                    <input class="form-control" id="seek-{{ $loop->iteration }}" type="search" autocomplete="off" maxlength="100" data-picker-input placeholder="{{ translate('address_choose_city') }}">
                                </x-k.field>
                                <div class="k-oldletter__found" data-picker-results aria-live="polite"></div>
                                <p class="k-oldletter__chosen" data-picker-chosen aria-live="polite"></p>
                                <button class="k-btn" type="submit" data-picker-submit disabled>{{ translate('address_legacy_use_city') }}</button>
                            </form>
                            <p class="k-oldletter__note">{{ translate('address_legacy_confirm_help') }}</p>
                        </div>
                    </article>
                @empty
                    @if ($search !== '')
                        <x-k.empty scene="search_none" :title="translate('no_old_address_is_written_that_way')"><x-slot:action><x-k.button :href="route('admin.address-system.legacy.index')">{{ translate('reset') }}</x-k.button></x-slot:action></x-k.empty>
                    @else
                        <x-k.empty scene="pin" :title="translate('address_legacy_nothing')" :text="translate('address_legacy_nothing_help')" />
                    @endif
                @endforelse
            </div>
        </div>
    </div>
@endsection
