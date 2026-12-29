@extends('layouts.admin.app')

@section('title', translate('All_Settings'))

@section('content')
    @php
        // Every group of the service is a room of the house, and is known by its picture before it is read.
        $scenes = ['store' => 'door', 'orders' => 'bag_full', 'reports' => 'card', 'catalog' => 'van', 'customers' => 'heart', 'marketing' => 'megaphone', 'sparkles' => 'shelf', 'settings' => 'lock', 'external' => 'rings'];
    @endphp
    <x-k.area name="delivery" script />
    <div class="content container-fluid" data-k-house="{{ translate('matching_settings') }}">
        <section class="k-pane k-night k-stage k-house">
            <div class="k-house__ask">
                <h1>{{ translate('All_Settings') }}</h1>
                <div class="k-search">
                    <x-k.icon name="search" :size="18" />
                    <input type="search" id="k-settings-search" class="k-input" autocomplete="off"
                           placeholder="{{ translate('what_do_you_want_to_change') }}"
                           aria-label="{{ translate('search_settings') }}"
                           aria-controls="k-settings-groups">
                </div>
                <p id="k-settings-count" aria-live="polite" data-k-all="{{ translate('settings_pages') }}: {{ $total }}">{{ translate('settings_pages') }}: {{ $total }}</p>
            </div>
            <nav class="k-house__rooms" aria-label="{{ translate('All_Settings') }}">
                @foreach ($groups as $place => $group)
                    <a href="#k-chamber-{{ $place }}">
                        <x-k.scene :name="$scenes[$group['icon']] ?? 'gift'" :height="74" />
                        <b>{{ $group['title'] }}</b>
                    </a>
                @endforeach
            </nav>
        </section>

        <div class="k-chambers" id="k-settings-groups">
            @foreach ($groups as $place => $group)
                <section class="k-chamber" id="k-chamber-{{ $place }}" data-k-settings-group>
                    <h2>{{ $group['title'] }} <span class="k-tab__count k-num" data-k-group-count>{{ count($group['items']) }}</span></h2>
                    <div class="k-chamber__doors">
                        @foreach ($group['items'] as $item)
                            <a href="{{ $item['url'] }}" data-k-settings-item data-keywords="{{ $item['keywords'] }}">
                                <b>{{ $item['title'] }}</b>
                                <span>{{ $item['description'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <div id="k-settings-empty" hidden>
            <x-k.empty scene="search_none" :title="translate('nothing_matches_that')"
                       :text="translate('try_a_different_word_or_browse_the_groups_above')">
                <x-slot:action><x-k.button data-k-house-again>{{ translate('show_all_settings') }}</x-k.button></x-slot:action>
            </x-k.empty>
        </div>
    </div>
@endsection
