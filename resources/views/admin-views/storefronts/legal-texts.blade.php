@extends('layouts.admin.app')

@use('App\Services\Storefront\StorefrontChoice')

@php
    $country = $board['country'];
    $title = translate('legal_texts') . ': ' . StorefrontChoice::nameOf(country: $country);
    $types = collect($board['required'])->pluck('type')->unique()->values();
    $locales = collect($board['required'])->pluck('locale')->unique()->values();
    $inUtc = static fn ($moment): string => (string) $moment?->copy()->utc()->format('Y-m-d H:i');
    $paperOf = static fn (string $type): string => match ($type) {
        'terms' => translate('legal_paper_terms'),
        'privacy' => translate('legal_paper_privacy'),
        'refund' => translate('legal_paper_refund'),
        'return' => translate('legal_paper_return'),
        'cancellation' => translate('legal_paper_cancellation'),
        'shipping' => translate('legal_paper_shipping'),
        default => ucfirst(str_replace('_', ' ', $type)),
    };
    $languageOf = static fn (string $locale): string => match ($locale) {
        'ar' => translate('Arabic'),
        'en' => translate('english'),
        default => strtoupper($locale),
    };
    $nameOfPerson = static fn ($id): string => $board['people'][$id] ?? (translate('admin') . ' ' . $id);
@endphp

@section('title', $title)

@section('content')
    <x-k.area name="markets" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$title" :subtitle="translate('a_text_is_written_by_one_admin_approved_by_another_and_published_from_a_day')" :back="route('admin.storefronts.index') . '#storefront-' . $country" :backLabel="translate('storefronts')">
            <x-slot:actions><x-k.flag :market="$country" :size="40" /></x-slot:actions>
        </x-k.page-header>

        @include('admin-views.storefronts.markets.partials._errors')

        @if ($board['is_grandfathered'])
            <x-k.empty scene="receipt" :title="translate('this_storefront_keeps_the_documents_it_has_always_had_its_texts_are_not_written_here')" />
        @elseif (!$tableExists)
            <x-k.word tone="warning"><p role="alert">{{ translate('the_table_of_legal_texts_does_not_exist_yet_run_the_migrations') }}</p></x-k.word>
        @else
            @php
                $versions = collect($board['texts'])->groupBy(static fn (array $entry): string => $entry['text']->document_type . '.' . $entry['text']->locale);
                $needed = collect($board['required'])->keyBy(static fn (array $one): string => $one['type'] . '.' . $one['locale']);
                $papers = $needed->keys()->merge($versions->keys())->unique()->values();
                $worked = preg_match('/-(\d+)\z/', (string) old('_step'), $step) === 1
                    ? $versions->search(static fn ($entries): bool => $entries->contains(static fn (array $entry): bool => $entry['text']->id === (int) $step[1]))
                    : (old('_step') === 'draft' ? old('document_type') . '.' . old('locale') : null);
                $opened = $papers->contains($worked) ? $worked : ($papers->first(static fn (string $paper): bool => empty($needed[$paper]['in_force']) || $needed[$paper]['in_force']->revoked_at) ?? $papers->first());
                $standing = $needed->filter(static fn (array $one): bool => $one['in_force'] && !$one['in_force']->revoked_at)->count();
            @endphp

            {{-- The desk of the lawyer: a file for every paper the shop needs, a sheet for each language, sealed where it is in force. --}}
            <section class="k-lawdesk" aria-label="{{ translate('what_this_storefront_needs') }}">
                <p class="k-lawdesk__said"><b class="k-num">{{ $standing }}</b><span>{{ translate('papers_in_force') }}</span><small>{{ translate('papers_that_are_needed') }}: <span class="k-num">{{ $needed->count() }}</span></small></p>
                <nav class="k-lawfiles" data-k-street>
                    @foreach ($types as $type)
                        <div class="k-lawfile">
                            <b>{{ $paperOf($type) }}</b>
                            <div>
                                @foreach ($needed->where('type', $type) as $key => $required)
                                    @php
                                        $text = $required['in_force'];
                                        $begun = $text ? null : ($versions[$key] ?? collect())->first();
                                    @endphp
                                    <a @class(['k-lawsheet', 'is-sealed' => $text && !$text->revoked_at, 'is-revoked' => $text?->revoked_at, 'is-begun' => $begun, 'is-chosen' => $key === $opened]) href="#paper-{{ $required['type'] }}-{{ $required['locale'] }}" data-k-gate="{{ $key }}"
                                       data-required="{{ $required['type'] }}.{{ $required['locale'] }}" data-in-force="{{ $text ? 'yes' : 'no' }}" @if ($key === $opened) aria-current="true" @endif>
                                        <span class="k-lawsheet__paper" aria-hidden="true"><i></i></span>
                                        <span class="k-lawsheet__name">{{ $languageOf($required['locale']) }}</span>
                                        @if ($text)
                                            <small @class(['is-bad' => $text->revoked_at])>{{ $text->revoked_at ? translate('revoked') : translate('version') . ' ' . $text->version }}</small>
                                            <span class="visually-hidden">{{ translate('from') }} {{ $inUtc($text->effective_from) }} UTC</span>
                                        @else
                                            <small @class(['is-bad' => !$begun])>{{ $begun ? translate('legal_text_status_' . $begun['text']->status) : translate('not_written_yet') }}</small>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </nav>
            </section>

            @foreach ($papers as $paper)
                @php [$type, $locale] = explode('.', $paper); @endphp
                <section @class(['k-inside', 'k-lawpaper', 'is-shown' => $paper === $opened]) id="paper-{{ $type }}-{{ $locale }}" aria-label="{{ $paperOf($type) }}, {{ $languageOf($locale) }}">
                    <h2 class="k-lawpaper__name">{{ $paperOf($type) }}<small>{{ $languageOf($locale) }}</small></h2>
                    @forelse ($versions[$paper] ?? [] as $entry)
                        @include('admin-views.storefronts.partials._legal-version', ['text' => $entry['text'], 'steps' => $entry['steps']])
                    @empty
                        <p class="k-lawpaper__none"><x-k.icon name="file" :size="22" />{{ translate('no_version_of_this_paper_yet') }}</p>
                    @endforelse
                </section>
            @endforeach

            @if ($canWrite)
                <details class="k-deed k-lawdraft" @if (old('_step') === 'draft') open @endif><summary><x-k.icon name="edit" :size="19" />{{ translate('write_a_draft_from_a_template') }}</summary>
                    <form method="POST" action="{{ route('admin.storefronts.legal-texts.draft', $country) }}">@csrf
                        <input type="hidden" name="_step" value="draft">
                        <div class="k-askings">
                            <x-k.field :label="translate('document')" for="draft-document-type">
                                <select class="form-select" id="draft-document-type" name="document_type" required data-k-of-the-paper="0">
                                    @foreach ($types as $type)
                                        <option value="{{ $type }}" @selected((old('_step') === 'draft' ? old('document_type') : strstr((string) $opened, '.', true)) === $type)>{{ $paperOf($type) }}</option>
                                    @endforeach
                                </select>
                            </x-k.field>
                            <x-k.field :label="translate('language')" for="draft-locale">
                                <select class="form-select" id="draft-locale" name="locale" required data-k-of-the-paper="1">
                                    @foreach ($locales as $locale)
                                        <option value="{{ $locale }}" @selected((old('_step') === 'draft' ? old('locale') : substr((string) strstr((string) $opened, '.'), 1)) === $locale)>{{ $languageOf($locale) }}</option>
                                    @endforeach
                                </select>
                            </x-k.field>
                        </div>
                        <x-k.field :label="translate('the_template_to_start_from')" for="draft-template" required :hint="translate('the_text_is_html_scripts_styles_forms_and_frames_are_removed_when_it_is_saved')">
                            <textarea class="form-control" id="draft-template" name="template" rows="9" required dir="auto">{{ old('_step') === 'draft' ? old('template') : '' }}</textarea>
                        </x-k.field>
                        <x-k.button type="submit" variant="primary">{{ translate('write_the_draft') }}</x-k.button>
                    </form>
                </details>
            @endif
        @endif
    </div>
@endsection
