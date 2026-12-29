@extends('layouts.admin.app')

@section('title', translate('App_Builder_Pages'))

@section('content')
    @php $shapes = app(\App\Services\Theme\SectionRegistry::class)->types(); @endphp
    <div class="content container-fluid k-studio">
        @include('admin-views.app-builder._nav', ['current' => 'pages', 'title' => translate('App_Builder_Pages')])

        @if (!$ready)
            <x-k.empty scene="door" :title="translate('the_pages_table_has_not_been_migrated_yet_run_php_artisan_migrate_to_manage_pages')" />
        @elseif (!$theme)
            <x-k.empty scene="door" :title="translate('create_a_theme_before_adding_pages')">
                <x-slot:action><a class="k-btn k-btn--primary" href="{{ route('admin.theme.index') }}">{{ translate('Theme_Management') }}</a></x-slot:action>
            </x-k.empty>
        @else
            {{-- The pages as phones on a table, each showing the sections that stand on it. The empty phone is the next page. --}}
            <ul class="k-phones">
                @forelse ($pages as $page)
                    <li class="k-pagephone {{ $page['enabled'] ? '' : 'is-off' }} {{ $page['slug'] === 'home' ? 'is-home' : '' }} {{ in_array($page['slug'], ['header', 'footer'], true) ? 'is-everywhere is-' . $page['slug'] : '' }}">
                        <div class="k-phone" aria-hidden="true">
                            <div class="k-phone__screen">
                                <div class="k-pagephone__drawn">
                                    @foreach ($drawn[$page['slug']] ?? [] as $kind)<x-k.shape :kind="$kind" :of="$shapes[$kind]['preview'] ?? 'block'" />@endforeach
                                </div>
                                @if ($page['enabled'])
                                    @if (empty($drawn[$page['slug']]))<span class="k-pagephone__bare">{{ translate('no_sections_yet') }}</span>@endif
                                @else
                                    <span class="k-pagephone__asleep"><x-k.icon name="power" :size="22" /></span>
                                @endif
                            </div>
                        </div>
                        <div class="k-pagephone__said">
                            <div class="fw-bold">{{ $page['kind'] === 'system' ? translate($page['title']) : $page['title'] }}</div>
                            <code dir="ltr">{{ $page['slug'] }}</code>
                            {{-- A built-in page is one the engine guarantees: the storefront and the app both look for it by name, so it can be renamed and never removed. --}}
                            <span class="k-pagephone__of">{{ translate($page['kind'] === 'system' ? 'built_in' : $page['channel']) }}@if (!$page['enabled'])<b>{{ translate('off') }}</b>@endif</span>
                        </div>
                        <div class="k-pagephone__ways">
                            @if ($draft)
                                <a class="k-btn k-btn--secondary k-btn--sm k-pagephone__compose" href="{{ route('admin.theme.builder.index', ['page' => $page['slug'], 'version' => $draft->id, 'channel' => $channel]) }}">{{ translate('compose') }}</a>
                            @endif
                            @if ($editable && $page['kind'] !== 'system')
                                <form action="{{ route('admin.app-builder.pages.update') }}" method="post">
                                    @csrf
                                    <input type="hidden" name="page_id" value="{{ $page['id'] ?? '' }}">
                                    <input type="hidden" name="enabled" value="{{ $page['enabled'] ? 0 : 1 }}">
                                    <button type="submit" class="k-round k-round--small" aria-label="{{ $page['enabled'] ? translate('turn_off') : translate('turn_on') }}" title="{{ $page['enabled'] ? translate('turn_off') : translate('turn_on') }}"><x-k.icon name="power" :size="16" /></button>
                                </form>
                                <form action="{{ route('admin.app-builder.pages.delete') }}" method="post" onsubmit="return confirm('{{ asked(translate('delete_this_page_and_its_sections')) }}')">
                                    @csrf
                                    <input type="hidden" name="page_id" value="{{ $page['id'] ?? '' }}">
                                    <button type="submit" class="k-round k-round--small k-round--away" aria-label="{{ translate('delete') }}" title="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></button>
                                </form>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="k-pagephone"><x-k.empty :title="translate('no_pages_yet')" icon="smartphone" /></li>
                @endforelse
                @if ($editable)
                    <li class="k-pagephone is-new">
                        <button type="button" class="k-phone" data-bs-toggle="modal" data-bs-target="#ab-new-page"><span class="k-phone__screen"><x-k.icon name="plus" :size="26" /><b>{{ translate('add_a_page') }}</b></span></button>
                    </li>
                @endif
            </ul>

            <section class="k-under">
                {{-- Said here because it is the question a merchant asks the moment they add a second page: the app has to be able to reach it. --}}
                <p class="k-under__said"><x-k.icon name="info" :size="18" /> {{ translate('a_new_page_is_composed_here_and_served_by_the_api_the_app_reaches_it_once_a_release_links_to_it') }}</p>
                <details class="k-under__more" @if (!$allGood) open @endif>
                    <summary>{{ translate('server_readiness') }}@if ($allGood)<span class="is-well">{{ translate('all_good') }}</span>@else<span class="is-ill">{{ translate('needs_attention') }}</span>@endif<x-k.icon name="chevron-down" :size="16" /></summary>
                    @include('admin-views.app-builder._readiness', ['checks' => $health])
                </details>
                @if (!$editable)<p class="k-under__said">{{ translate('you_do_not_have_permission_to_edit_a_theme') }}</p>@endif
            </section>

            @if ($editable)
                <x-k.dialog id="ab-new-page" size="narrow" :title="translate('add_a_page')">
                    <form action="{{ route('admin.app-builder.pages.store') }}" method="post" class="k-newpage">
                        @csrf
                        <x-k.field :label="translate('name')" for="ab-title" :required="true">
                            <input type="text" id="ab-title" name="title" class="k-input" required maxlength="120" placeholder="{{ translate('offers') }}">
                        </x-k.field>
                        <x-k.field :label="translate('address_optional')" for="ab-slug" :hint="translate('left_empty_it_is_made_from_the_name')">
                            <input type="text" id="ab-slug" name="slug" class="k-input" dir="ltr" maxlength="60" placeholder="offers">
                        </x-k.field>
                        <label class="k-agree" for="ab-shared"><input type="checkbox" name="shared" value="1" class="k-tick" id="ab-shared"><span>{{ translate('the_website_and_the_app_both_show_this_page') }}</span></label>
                        <button type="submit" class="k-btn k-btn--primary k-btn--block">{{ translate('Add_Page') }}</button>
                    </form>
                </x-k.dialog>
            @endif
        @endif
    </div>
@endsection
