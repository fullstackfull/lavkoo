@extends('layouts.admin.app')

@section('title', translate('rules_for_the_robots'))

@section('content')
    <x-k.area name="system" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('rules_for_the_robots')" :subtitle="translate('search_engines_read_this_file_first_and_keep_to_it')">
            <x-slot:actions>
                @if(file_exists(base_path('robots.txt')))
                    <a class="k-btn k-btn--ghost" href="{{ url('/robots.txt') }}" target="_blank"><x-k.icon name="external" :size="16" /> {{ translate('see_the_file_as_it_is_served') }}</a>
                @else
                    <button type="button" class="k-btn k-btn--ghost" disabled>{{ translate('there_is_no_file_yet') }}</button>
                @endif
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.seo-settings._inline-menu')

        @if(config('app.mode') == 'demo')
            <p class="k-told"><x-k.icon name="info" :size="20" /><span>{{ translate('This_feature_is_disabled_for_demo.') }}</span></p>
        @endif

        <form action="{{ route('admin.seo-settings.update-robot-text') }}" method="post" data-k-robots
              data-k-everybody="{{ translate('every_robot') }}" data-k-nowhere="{{ translate('may_not_read_anything') }}" data-k-everywhere="{{ translate('may_read_everything') }}"
              data-k-shut="{{ translate('stays_out_of') }}" data-k-open="{{ translate('may_read') }}" data-k-map="{{ translate('finds_the_site_map_at') }}" data-k-not-understood="{{ translate('a_line_robots_do_not_understand') }}">
            @csrf
            <x-k.bench style="--k-side: 42%">
                <div class="k-pane k-sheet">
                    <x-k.field :label="translate('the_file')" for="robot_text" :hint="translate('the_shop_writes_it_by_itself_you_may_change_it')">
                        <textarea class="form-control k-code-well" name="robot_text" id="robot_text" rows="14" dir="ltr" spellcheck="false" placeholder="User-agent: *">{{ $content }}</textarea>
                    </x-k.field>
                    <x-k.save>
                        <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                        <button type="submit" class="k-btn k-btn--primary {{ config('app.mode') != 'demo' ? '' : 'call-demo-alert' }}">{{ translate('save') }}</button>
                    </x-k.save>
                </div>
                <x-slot:side>
                    <section class="k-pane k-robots" aria-live="polite">
                        <h2>{{ translate('what_it_says') }}</h2>
                        <ul data-k-robots-said></ul>
                        <p data-k-robots-none hidden>{{ translate('it_says_nothing_so_every_robot_reads_everything') }}</p>
                    </section>
                </x-slot:side>
            </x-k.bench>
        </form>
    </div>
@endsection
