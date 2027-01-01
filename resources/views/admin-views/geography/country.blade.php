@extends('layouts.admin.app')

@section('title', $name)

@section('content')
    @php
        $here = static fn (string $to): string => route("admin.geography.import.{$to}", $country);
        $tones = ['published' => 'success', 'replaced' => 'neutral', 'held' => 'warning', 'failed' => 'danger', 'staged' => 'info', 'waiting' => 'info'];
        $comparable = $releases->where('is_here', true)->unique('release_id')->values();
        $standing = $releases->firstWhere('state', 'published');
        $templateLevels = array_column($template['levels'], null, 'code');
        $ofTheForm = array_filter(array_diff(\App\Enums\Geography\PlaceLevel::codes(), ['country', 'area']), static fn (string $code): bool => isset($templateLevels[$code]) || collect($levels)->contains('code', $code));
    @endphp
    <x-k.area name="markets" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$name" :subtitle="translate('what_is_here_of_the_country')" :back="route('admin.geography.import.index')" :back-label="translate('import_and_coverage')">
            <x-slot:actions>
                @if ($mayImport)<form method="POST" action="{{ route('admin.geography.import.ask') }}">@csrf<input type="hidden" name="what" value="country"><input type="hidden" name="country" value="{{ $country }}"><x-k.button type="submit" variant="primary" icon="refresh">{{ translate('bring_this_country_in_again') }}</x-k.button></form>@endif
                <x-k.button icon="pin" :href="route('admin.geography.directory.index', ['country' => $country])">{{ translate('walk_through_its_places') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @if ($works->isNotEmpty())<section class="k-world__part">@include('admin-views.geography.partials._works')</section>@endif

        <ol class="k-world__levelroad">
            @foreach ($levels as $level)
                @php($all = (int) $level['active'])
                <li @class(['is-none' => $all === 0])>
                    <h2>@include('admin-views.geography.partials._level', ['code' => $level['code'], 'names' => $level['names']])</h2>
                    <b class="k-num">{{ number_format($all) }}</b>
                    @if ($level['known'])<p>{{ translate('of_all_known') }} <b class="k-num">{{ number_format($level['known']) }}</b> <small><a class="k-link" href="{{ $level['known_from']['url'] }}" target="_blank" rel="noopener noreferrer" dir="ltr">{{ $level['known_from']['name'] }}</a>{{ session('direction') === 'rtl' ? '،' : ',' }} <span class="k-num">{{ $level['known_from']['read_on'] }}</span></small></p>@else<p class="k-note">{{ translate('nobody_says_how_many_there_are') }}</p>@endif
                    @if ($all > 0)
                        <dl>
                            @foreach (['with_arabic' => 'with_an_arabic_name', 'with_english' => 'with_an_english_name', 'with_postcode' => 'with_a_postcode'] as $column => $says)
                                <div><dt>{{ translate($says) }}</dt><dd><i style="--k-part: {{ round(($level[$column] ?? 0) / $all * 100, 1) }}" aria-hidden="true"></i><span class="k-num">{{ number_format($level[$column] ?? 0) }}</span></dd></div>
                            @endforeach
                            @foreach (['selectable' => 'offered_to_customers', 'of_one_name' => 'same_name_in_the_same_place', 'without_point' => 'without_a_point', 'historic' => 'place_status_historic', 'merged' => 'place_status_merged', 'held' => 'place_status_held', 'checked' => 'looked_at_by_a_person'] as $column => $says)
                                @if (($level[$column] ?? 0) > 0)<div><dt>{{ translate($says) }}</dt><dd><span class="k-num">{{ number_format($level[$column]) }}</span></dd></div>@endif
                            @endforeach
                        </dl>
                    @else
                        <p>{{ translate($standing ? 'the_source_names_none' : 'not_brought_in_yet') }}</p>
                    @endif
                </li>
            @endforeach
        </ol>

        <div class="k-world">
            <section class="k-world__part">
                <h2 class="k-title">{{ translate('releases_of_the_country') }}</h2>
                @if ($releases->isEmpty())<p class="k-note">{{ translate('not_brought_in_yet') }}</p>@endif
                <ul class="k-world__releases">
                    @foreach ($releases as $release)
                        @php($counts = json_decode($release->counts ?? '[]', true) ?? [])
                        <li>
                            <div><b class="k-num">{{ $release->version }}</b> <x-k.badge :tone="$tones[$release->state] ?? 'neutral'">{{ translate('country_state_' . $release->state) }}</x-k.badge>
                                <p><span>{{ $release->source ?? $release->source_code }}@if ($release->licence) ({{ $release->licence }})@endif</span><time>{{ dateForItsReaders(date: $release->published_at ?? $release->updated_at, format: 'j F Y, H:i') }}</time></p>
                                <p>@foreach (['new' => 'places_new', 'changed' => 'places_changed', 'same' => 'places_same', 'missing' => 'places_no_longer_named'] as $what => $says)<span>{{ translate($says) }}: <b class="k-num">{{ number_format($counts[$what] ?? 0) }}</b></span>@endforeach</p>
                                <p class="k-note" dir="ltr">sha256 {{ substr((string) $release->fingerprint, 0, 16) }}…</p></div>
                            @if ($mayImport && $release->state === 'published' && ($release->previous_id || $release->kind === 'file'))
                                <form method="POST" action="{{ $here('restore') }}" data-k-asks="{{ translate('go_back_to_the_release_before_sure') }}">@csrf<input type="hidden" name="source" value="{{ $release->source_code }}"><x-k.button type="submit" icon="undo">{{ translate('go_back_to_the_release_before') }}</x-k.button></form>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($comparable->count() > 1)
                    <form method="GET" action="{{ $here('compare') }}" class="k-world__compare">
                        <x-k.field :label="translate('the_older_one')" for="compare-first"><select class="form-select" id="compare-first" name="first">@foreach ($comparable as $release)<option value="{{ $release->release_id }}" @selected($loop->index === 1)>{{ $release->version }}</option>@endforeach</select></x-k.field>
                        <x-k.field :label="translate('the_newer_one')" for="compare-second"><select class="form-select" id="compare-second" name="second">@foreach ($comparable as $release)<option value="{{ $release->release_id }}" @selected($loop->first)>{{ $release->version }}</option>@endforeach</select></x-k.field>
                        <x-k.button type="submit">{{ translate('compare_the_two') }}</x-k.button>
                    </form>
                @endif
                @if ($problems->isNotEmpty())
                    <h2 class="k-title">{{ translate('what_was_set_apart') }}</h2>
                    @foreach ($problems as $problem => $rows)
                        <details class="k-world__deed"><summary>{{ translate('place_problem_' . $problem) }}</summary><ul class="k-world__rows">@foreach ($rows as $one)<li><bdi class="k-num">{{ $one->ref }}</bdi> <span dir="auto">{{ $one->detail }}</span></li>@endforeach</ul></details>
                    @endforeach
                @endif
            </section>

            <aside>
                @if ($mayImport)
                    <section class="k-world__part"><h2 class="k-title">{{ translate('a_file_of_your_own') }}</h2><p class="k-note">{{ translate('a_file_completes_what_is_missing') }}</p>@include('admin-views.geography.partials._upload', ['country' => $country, 'level' => collect($levels)->firstWhere('active', 0)['code'] ?? null])</section>
                    <details class="k-world__deed" @if ($errors->has('levels*')) open @endif><summary><x-k.icon name="layers" :size="17" />{{ translate('levels_of_the_country') }}</summary>
                        <form method="POST" action="{{ $here('levels') }}" data-k-asks="{{ translate('keep_the_levels_sure') }}">@csrf
                            <p class="k-note">{{ translate('levels_of_the_country_help') }}</p>
                            @foreach ($ofTheForm as $code)
                                @php($one = $templateLevels[$code] ?? [])
                                <fieldset class="k-world__level1"><legend>{{ translate('level_' . $code) }}</legend>
                                    <x-k.field :label="translate('address_name_ar')" for="level-{{ $code }}-ar"><input class="form-control" id="level-{{ $code }}-ar" name="levels[{{ $code }}][ar]" value="{{ $one['names']['ar'] ?? '' }}" maxlength="60" dir="auto"></x-k.field>
                                    <x-k.field :label="translate('address_name_en')" for="level-{{ $code }}-en"><input class="form-control" id="level-{{ $code }}-en" name="levels[{{ $code }}][en]" value="{{ $one['names']['en'] ?? '' }}" maxlength="60" dir="auto"></x-k.field>
                                    <x-k.field :label="translate('is_it_asked_for')" for="level-{{ $code }}-use"><select class="form-select" id="level-{{ $code }}-use" name="levels[{{ $code }}][use]">@foreach (\App\Services\Geography\Directory\CountryForms::USES as $use)<option value="{{ $use }}" @selected(($one['use'] ?? 'hidden') === $use)>{{ translate('level_is_' . $use) }}</option>@endforeach</select></x-k.field>
                                    <label class="k-ticked"><input class="form-check-input" type="checkbox" name="levels[{{ $code }}][chosen]" value="1" @checked($one['chosen'] ?? (!collect($templateLevels)->contains('chosen', true) && \App\Enums\Geography\PlaceLevel::from($code)->isLivedIn()))><span>{{ translate('a_customer_may_stop_here') }}</span></label>
                                </fieldset>
                            @endforeach
                            <x-k.button type="submit" variant="primary">{{ translate('keep_the_levels') }}</x-k.button>
                        </form>
                        <form method="POST" action="{{ $here('levels.forget') }}" data-k-asks="{{ translate('back_to_the_shipped_levels_sure') }}">@csrf<x-k.button type="submit" variant="ghost">{{ translate('back_to_the_shipped_levels') }}</x-k.button></form>
                    </details>
                @endif
                @if ($form)<x-k.facts lines :items="[[translate('calling_code'), $form->callingCode], [translate('form_of_the_postcode'), $form->postalFormat], [translate('languages_of_the_country'), implode(', ', $form->languages)]]" />@endif
            </aside>
        </div>
    </div>
@endsection
