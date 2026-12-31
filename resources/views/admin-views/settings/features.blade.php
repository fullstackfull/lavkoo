@php
    use App\Services\Features\FeatureState;
    $__looks = [
        FeatureState::ON => ['tone' => 'success', 'says' => translate('feature_is_on'), 'many' => translate('features_that_are_on')],
        FeatureState::OFF => ['tone' => 'neutral', 'says' => translate('feature_is_off'), 'many' => translate('features_that_are_off')],
        FeatureState::NOT_YET => ['tone' => 'warning', 'says' => translate('feature_cannot_be_used_yet'), 'many' => translate('features_that_cannot_be_used_yet')],
    ];
@endphp
@extends('layouts.admin.app')

@section('title', translate('features_of_the_shop'))

@section('content')
    <x-k.area name="delivery" script />
    <div class="content container-fluid k-features" data-k-house="{{ translate('features_found') }}">
        <section class="k-pane k-night k-stage k-house">
            <div class="k-house__ask">
                <h1>{{ translate('features_of_the_shop') }}</h1>
                <div class="k-search">
                    <x-k.icon name="search" :size="18" />
                    <input type="search" id="k-settings-search" class="k-input" autocomplete="off" placeholder="{{ translate('which_feature_are_you_looking_for') }}"
                           aria-label="{{ translate('which_feature_are_you_looking_for') }}" aria-controls="k-settings-groups">
                </div>
                <nav class="k-features__counts" aria-label="{{ translate('show_only') }}">
                    <a href="{{ route('admin.settings.features.index') }}" @if ($show === null) aria-current="true" @endif><b class="k-num">{{ array_sum($counts) }}</b> {{ translate('all_features') }}</a>
                    @foreach ($__looks as $is => $look)
                        <a class="is-{{ $look['tone'] }}" href="{{ route('admin.settings.features.index', ['show' => $is]) }}" @if ($show === $is) aria-current="true" @endif><b class="k-num">{{ $counts[$is] }}</b> {{ $look['many'] }}</a>
                    @endforeach
                </nav>
                <p id="k-settings-count" class="visually-hidden" aria-live="polite" data-k-all=""></p>
            </div>
            <nav class="k-house__rooms" aria-label="{{ translate('parts_of_the_shop') }}">
                @foreach ($groups as $place => $group)
                    <a href="#k-chamber-{{ $place }}">
                        <x-k.scene :name="$group['scene']" :height="74" />
                        <b>{{ $group['title'] }}</b>
                    </a>
                @endforeach
            </nav>
        </section>

        @unless ($maySwitch)
            <div class="k-word"><x-k.icon name="lock" :size="17" /><p>{{ translate('you_may_read_this_page_and_the_main_administrator_switches') }}</p></div>
        @endunless

        <div class="k-chambers" id="k-settings-groups">
            @foreach ($groups as $place => $group)
                <section class="k-chamber" id="k-chamber-{{ $place }}" data-k-settings-group>
                    <h2>{{ $group['title'] }} <span class="k-tab__count k-num" data-k-group-count>{{ count($group['features']) }}</span></h2>
                    <ul class="k-features__list">
                        @foreach ($group['features'] as $key => $one)
                            @include('admin-views.settings.partials._feature', [...$one, 'look' => $__looks[$one['state']->is]])
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>

        <div id="k-settings-empty" hidden>
            <x-k.empty scene="search_none" :title="translate('no_feature_has_this_name')" :text="translate('try_a_different_word')">
                <x-slot:action><x-k.button data-k-house-again>{{ translate('show_all_features') }}</x-k.button></x-slot:action>
            </x-k.empty>
        </div>
    </div>
@endsection
