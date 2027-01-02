@extends('layouts.admin.app')

@section('title', $account?->name ?? translate('odoo_connect_an_odoo'))

@php
    $found = $known?->found ?? [];
    $companies_there = $found['companies'] ?? [];
    $wasSeen = $account !== null && $companies_there !== [];
    $at = match (true) { $account === null || ! $hasKey => 0, ! $wasSeen => 1, $streams === [] => 2, collect($streams)->where('state', '!=', 'off')->isEmpty() => 3, default => 4 };
    $notice = session('odoo_notice_address');
@endphp

@section('content')
    <x-k.area name="odoo" />
    <x-k.area name="connections" />
    <div class="content container-fluid">
        <x-k.page-header :title="$account?->name ?? translate('odoo_connect_an_odoo')" :back="route('admin.accounting.odoo.shops.index')" :back-label="translate('odoo_the_shops_and_odoo')" />
        @include('admin-views.odoo.engine._menu')

        <section class="k-pane k-night k-stage k-landing" aria-labelledby="k-landing-name">
            <div>
                <h2 id="k-landing-name">{{ [translate('odoo_first_say_where_it_is'), translate('odoo_now_look_at_it'), translate('odoo_now_say_which_company_keeps_what'), translate('odoo_now_open_the_stream'), translate('odoo_it_is_connected')][$at] }}</h2>
                <x-k.steps :items="[translate('odoo_address_and_key'), translate('odoo_a_first_look'), translate('odoo_company_and_market'), translate('odoo_what_goes_which_way')]" :at="$at" />
            </div>
            <x-k.scene :name="$at > 3 ? 'rings' : 'rings_apart'" :height="120" />
        </section>

        @if ($known?->held_because === 'another_database')
            <form method="POST" action="{{ route('admin.accounting.odoo.shops.connections.another', $account->id) }}" class="k-refused is-told" role="alert">
                @csrf
                <x-k.icon name="alert" :size="20" />
                <div><p>{{ translate('odoo_another_database_answers_here_now') }}</p>
                    <x-k.field :label="translate('reason')" for="odoo-another-reason" required><input class="form-control" id="odoo-another-reason" name="reason" type="text" maxlength="190" required></x-k.field>
                    <x-k.step-up id="odoo-another" />
                    <button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('odoo_it_is_meant_to_be_another_one') }}</button></div>
            </form>
        @endif

        @if ($notice)
            <div class="k-refused is-told" role="status"><x-k.icon name="link" :size="20" /><div><p>{{ translate('odoo_copy_this_address_now') }}</p><div class="k-copy"><code id="odoo-notice-address" dir="ltr">{{ $notice }}</code><button type="button" class="k-btn k-btn--secondary k-btn--sm copy-to-clipboard" data-id="#odoo-notice-address"><x-k.icon name="copy" :size="15" />{{ translate('copy') }}</button></div></div></div>
        @endif

        <div class="k-landing__two">
            <div class="k-sheet">
                @if ($isOurs)
                    <form method="POST" action="{{ $account === null ? route('admin.accounting.odoo.shops.connections.store') : route('admin.accounting.odoo.shops.connections.update', $account->id) }}">
                        @csrf
                        <x-k.part :title="translate('odoo_address_and_key')" :lead="translate('odoo_use_a_user_of_its_own')">
                            <x-k.line :label="translate('odoo_what_we_call_it')" for="name" required><input class="form-control" type="text" id="name" name="name" maxlength="80" required value="{{ old('name', $account?->name) }}"></x-k.line>
                            <x-k.line :label="translate('odoo_base_url')" for="base_url" required><input class="form-control" type="url" dir="ltr" id="base_url" name="base_url" required value="{{ old('base_url', $account?->setting('base_url', '')) }}" placeholder="https://odoo.example.com"></x-k.line>
                            <x-k.line :label="translate('odoo_api_key')" for="api_key" :hint="translate('odoo_api_key_write_only')" :required="! $hasKey"><input class="form-control" type="password" dir="ltr" id="api_key" name="api_key" autocomplete="new-password" @required(! $hasKey) placeholder="{{ $hasKey ? '••••••••' : '' }}"></x-k.line>
                            <x-k.line :label="translate('odoo_login')" for="login" :hint="translate('odoo_needed_up_to_release_18')"><input class="form-control" type="text" dir="ltr" id="login" name="login" value="{{ old('login', $account?->setting('login', '')) }}"></x-k.line>
                            <x-k.line :label="translate('odoo_database')" for="database" :hint="translate('odoo_needed_up_to_release_18_or_where_one_address_has_several')"><input class="form-control" type="text" dir="ltr" id="database" name="database" value="{{ old('database', $account?->setting('database', '')) }}"></x-k.line>
                        </x-k.part>
                        <x-k.step-up id="odoo-connection" action="credential_change" />
                        <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
                    </form>
                @else
                    <x-k.part :title="translate('odoo_address_and_key')" :lead="translate('odoo_this_one_keeps_the_books')">
                        <x-k.facts :items="[[translate('odoo_base_url'), $account->setting('base_url', '')], [translate('odoo_database'), $account->setting('database', '')], [translate('odoo_login'), $account->setting('login', '')]]" lines />
                        <a class="k-btn k-btn--secondary" href="{{ route('admin.accounting.odoo.index', array_filter(['entity' => $account->legal_entity_id])) }}">{{ translate('odoo_to_the_page_of_the_books') }}</a>
                    </x-k.part>
                @endif

                @if ($wasSeen)
                    <form method="POST" action="{{ route('admin.accounting.odoo.shops.connections.streams', $account->id) }}">
                        @csrf
                        <x-k.part :title="translate('odoo_a_new_stream')" :lead="translate('odoo_a_stream_is_one_part_of_the_shop_and_one_company')">
                            <x-k.line :label="translate('odoo_company')" for="company_id" required>
                                <select class="form-select" id="company_id" name="company_id" required>@foreach ($companies_there as $company)<option value="{{ $company['id'] }}" @selected((int) old('company_id') === $company['id'])>{{ $company['name'] }}@if ($company['currency']) ({{ $company['currency'] }})@endif</option>@endforeach</select>
                            </x-k.line>
                            @if (count($markets) > 1)
                                <x-k.line :label="translate('odoo_a_market')" for="storefront_country" :hint="translate('odoo_every_market_shares_one_company_or_each_has_its_own')">
                                    <select class="form-select" id="storefront_country" name="storefront_country"><option value="">{{ translate('every_market_of_the_shop') }}</option>@foreach ($markets as $market)<option value="{{ $market }}" @selected(old('storefront_country') === $market)>{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $market) }}</option>@endforeach</select>
                                </x-k.line>
                            @endif
                            <x-k.line :label="translate('odoo_sold_where')" for="channel" :hint="translate('odoo_a_narrower_stream_goes_before_a_wider_one')">
                                <select class="form-select" id="channel" name="channel"><option value="">{{ translate('every_channel_of_the_shop') }}</option>@foreach ($channels as $channel)<option value="{{ $channel->value }}" @selected(old('channel') === $channel->value)>{{ \App\Services\Odoo\Engine\Words::channel($channel->value) }}</option>@endforeach</select>
                            </x-k.line>
                            @if ($companies !== [])
                                <x-k.line :label="translate('odoo_selling_company')" for="legal_entity_id" required>
                                    <select class="form-select" id="legal_entity_id" name="legal_entity_id" required><option value="">{{ translate('odoo_choose_the_selling_company') }}</option>@foreach ($companies as $company)<option value="{{ $company->id }}" @selected((int) old('legal_entity_id') === (int) $company->id)>{{ $company->legal_name }} ({{ $company->country }})</option>@endforeach</select>
                                </x-k.line>
                            @endif
                        </x-k.part>
                        <button class="k-btn k-btn--primary" type="submit">{{ translate('odoo_add_the_stream') }}</button>
                    </form>
                @endif

                @if ($account !== null)
                    <form method="POST" action="{{ route('admin.accounting.odoo.shops.connections.writes', $account->id) }}">
                        @csrf
                        <input type="hidden" name="may_write" value="{{ $mayWrite ? 0 : 1 }}">
                        <x-k.part :title="translate($mayWrite ? 'odoo_it_may_be_written_to' : 'odoo_it_is_only_read')" :lead="translate('odoo_each_domain_has_its_own_switch_besides')">
                            <x-k.line :label="translate('reason')" for="odoo-writes-reason" required><input class="form-control" type="text" id="odoo-writes-reason" name="reason" maxlength="190" required></x-k.line>
                        </x-k.part>
                        <x-k.step-up id="odoo-writes" action="integration_switch" :words="false" />
                        <button class="k-btn k-btn--secondary" type="submit">{{ translate($mayWrite ? 'odoo_only_read_from_now_on' : 'odoo_allow_writing_over_it') }}</button>
                    </form>
                    <x-k.part :title="translate('odoo_let_odoo_say_when_something_changed')" :lead="translate('odoo_a_notice_only_makes_us_read_earlier')">
                        <div class="k-landing__doors">
                            <form method="POST" action="{{ route('admin.accounting.odoo.shops.connections.notices', $account->id) }}">@csrf<x-k.step-up id="odoo-notices" /><button class="k-btn k-btn--secondary" type="submit">{{ translate($known?->notice_key ? 'odoo_make_a_new_address' : 'odoo_make_an_address') }}</button></form>
                            @if ($known?->notice_key)<form method="POST" action="{{ route('admin.accounting.odoo.shops.connections.notices.close', $account->id) }}">@csrf @method('DELETE')<button class="k-btn k-btn--ghost" type="submit">{{ translate('odoo_close_the_address') }}</button></form>@endif
                        </div>
                    </x-k.part>
                    @if ($isOurs && $streams === [])
                        <form method="POST" action="{{ route('admin.accounting.odoo.shops.connections.destroy', $account->id) }}" class="k-landing__gone">@csrf @method('DELETE')<x-k.step-up id="odoo-gone" /><button class="k-btn k-btn--ghost" type="submit"><x-k.icon name="trash" :size="16" />{{ translate('odoo_remove_the_connection') }}</button></form>
                    @endif
                @endif
            </div>

            <aside class="k-turned" aria-labelledby="k-turned-name">
                <h2 id="k-turned-name">{{ translate('odoo_what_was_found_there') }}</h2>
                @if ($account === null)
                    <p>{{ translate('odoo_save_first_then_look') }}</p>
                @else
                    <form method="POST" action="{{ route('admin.accounting.odoo.shops.connections.look', $account->id) }}">@csrf<button class="k-btn {{ $at === 1 ? 'k-btn--primary' : 'k-btn--secondary' }} k-btn--block" type="submit" @disabled(! $hasKey)><x-k.icon name="eye" :size="17" />{{ translate($wasSeen ? 'odoo_look_again' : 'odoo_look_at_it') }}</button><p>{{ translate('odoo_a_look_changes_nothing') }}</p></form>
                    @if ($wasSeen)
                        <dl>
                            <dt>{{ translate('odoo_server_version') }}</dt><dd><bdi>{{ $found['version'] ?? '—' }}</bdi></dd>
                            <dt>{{ translate('odoo_looked_at') }}</dt><dd>{{ dateForItsReaders($known->looked_at, 'j M Y, H:i') }}</dd>
                        </dl>
                        <h3 class="is-plain">{{ translate('odoo_companies_and_warehouses') }}</h3>
                        <ul class="k-landing__found">
                            @foreach ($companies_there as $company)
                                <li><b><bdi>{{ $company['name'] }}</bdi></b> <small>{{ $company['currency'] }}</small>
                                    @foreach (collect($found['warehouses'] ?? [])->where('company', $company['id']) as $warehouse)<span><x-k.icon name="warehouse" :size="15" /><bdi>{{ $warehouse['name'] }} ({{ $warehouse['code'] }})</bdi></span>@endforeach
                                </li>
                            @endforeach
                        </ul>
                        @php $lacks = collect($found['rights'] ?? [])->map(fn (?array $rights, string $model): ?string => $rights === null ? translate('odoo_is_not_installed_there') : (in_array(false, $rights, true) ? translate('odoo_the_user_may_not_do_all') : null))->filter(); @endphp
                        @if ($lacks->isNotEmpty())<h3>{{ translate('odoo_what_is_missing_there') }}</h3><ul>@foreach ($lacks as $model => $why)<li><code dir="ltr">{{ $model }}</code> {{ $why }}</li>@endforeach</ul>@endif
                    @endif
                @endif
                @if ($streams !== [])
                    <h3 class="is-plain">{{ translate('odoo_streams_over_it') }}</h3>
                    <ul class="k-landing__found">@foreach ($streams as $stream)<li><a href="{{ route('admin.accounting.odoo.shops.streams.show', $stream['row']->id) }}"><b><bdi>{{ sideBySide([$stream['name'], $stream['row']->company_name]) }}</bdi></b></a> @include('admin-views.odoo.engine._state', ['state' => $stream['state']])</li>@endforeach</ul>
                @endif
            </aside>
        </div>
    </div>
@endsection
