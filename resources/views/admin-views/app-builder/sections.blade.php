@extends('layouts.admin.app')

@section('title', translate('App_Builder_Sections'))

@section('content')
    <div class="content container-fluid k-studio" data-k-catalogue data-search="#ab-search" data-families="#ab-filters [data-family]" data-cards=".ab-card">
        @include('admin-views.app-builder._nav', ['current' => 'sections', 'title' => translate('App_Builder_Sections')])

        {{-- What can be put on a page, as a catalogue rather than as a dropdown seen only while adding one. A merchant planning a page needs to know what exists before they open the
             composer, and a section the app cannot draw needs to say so here rather than after publishing. --}}
        <div class="k-catalogue__sift">
            <div class="k-search"><x-k.icon name="search" :size="18" /><input type="search" id="ab-search" class="k-input" placeholder="{{ translate('search_sections') }}" aria-label="{{ translate('search_sections') }}"></div>
            <div class="k-catalogue__families" id="ab-filters" role="group" aria-label="{{ translate('sections') }}">
                <button type="button" data-family="" aria-pressed="true">{{ translate('all') }}</button>
                @foreach ($catalogue as $familyKey => $family)
                    <button type="button" data-family="{{ $familyKey }}" aria-pressed="false">{{ translate($family['label']) }} <span class="k-num">{{ count($family['types']) }}</span></button>
                @endforeach
            </div>
        </div>

        <div class="k-catalogue" id="ab-sections">
            @foreach ($catalogue as $familyKey => $family)
                <section class="k-catalogue__family" data-k-family>
                    <h2 class="k-title">{{ translate($family['label']) }}</h2>
                    <ul>
                        @foreach ($family['types'] as $key => $type)
                            <li class="k-specimen ab-card" data-family="{{ $familyKey }}" data-search="{{ strtolower(translate($type['label']) . ' ' . $key . ' ' . translate($type['hint'] ?? '')) }}">
                                <span class="k-specimen__sheet"><x-k.shape :of="$type['preview'] ?? 'block'" /></span>
                                <div>
                                    <h3>{{ translate($type['label']) }}</h3>
                                    <p>{{ translate($type['hint'] ?? '') }}</p>
                                    @if (!in_array('customer_app', $type['channels'] ?? [], true))
                                        <span class="k-specimen__only">{{ translate('website_only') }}</span>
                                    @endif
                                    @if (count($type['variants'] ?? []) > 1)
                                        <details class="k-specimen__styles">
                                            <summary>{{ translate('styles') }}: <span class="k-num">{{ count($type['variants']) }}</span></summary>
                                            <span>{{ collect($type['variants'])->map(static fn (string $variant): string => translate($variant))->implode(getDefaultLanguage() === 'sa' ? '، ' : ', ') }}</span>
                                        </details>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
        <x-k.empty hidden data-k-catalogue-none scene="search_none" :title="translate('no_section_matches_what_you_wrote')" />
    </div>
@endsection
