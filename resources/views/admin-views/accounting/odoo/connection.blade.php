@extends('layouts.admin.app')

@section('title', translate('Odoo_Accounting'))

@php
    $hasAddress = filled($connection?->setting('base_url', ''));
    $isKnown = $serverVersion || $transport !== \App\Services\Accounting\Odoo\OdooTransport::Unknown;
    $steps = [
        ['name' => translate('odoo_where_the_instance_is'), 'done' => $hasAddress, 'to' => '#odoo-address'],
        ['name' => translate('odoo_api_key'), 'done' => $hasKey, 'to' => '#odoo-key-part'],
        ['name' => translate('odoo_test_the_connection'), 'done' => $isKnown, 'to' => '#odoo-answer'],
    ];
    $next = collect($steps)->search(fn (array $step): bool => ! $step['done']);
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Odoo_Accounting')" />
        @include('admin-views.accounting.odoo._books-menu')

        <section @class(['k-pane k-night k-stage k-books', 'is-apart' => $next !== false]) aria-labelledby="k-books-name">
            <div class="k-books__pair">
                <span><b>{{ translate('odoo_leg_ledger') }}</b><small>LAVKOO</small></span>
                <x-k.scene :name="$next === false ? 'rings' : 'rings_apart'" :height="140" />
                <span><b>{{ translate('odoo_leg_odoo') }}</b><small dir="ltr">{{ $serverVersion ?: 'Odoo' }}</small></span>
            </div>
            <h2 id="k-books-name">{{ $next === false ? translate('the_two_books_know_each_other') : translate('the_two_books_do_not_know_each_other_yet') }}</h2>
            <p>{{ translate('odoo_accounting_subtitle') }}</p>
            <ol class="k-books__steps">
                @foreach ($steps as $place => $step)
                    <li @class(['is-done' => $step['done'], 'is-next' => $place === $next])><a href="{{ $step['to'] }}"><i>@if ($step['done'])<x-k.icon name="check" :size="15" />@else{{ $place + 1 }}@endif</i>{{ $step['name'] }}</a></li>
                @endforeach
            </ol>
        </section>

        {{-- The four switches, shown and not operable: they are environment settings, and a button here would be lying. --}}
        <section class="k-part" aria-labelledby="k-four-name">
            <header class="k-part__head"><h2 class="k-part__title" id="k-four-name">{{ translate('odoo_switches') }}</h2><p class="k-part__lead">{{ translate('odoo_switches_help') }}</p></header>
            <ol class="k-four">
                @foreach ($switches as $switch)
                    <li @class(['is-open' => $switch['on']])>
                        <span class="k-four__lock"><x-k.icon :name="$switch['on'] ? 'unlock' : 'lock'" :size="22" /></span>
                        <b>{{ translate($switch['key']) }}</b>
                        <x-k.badge :tone="$switch['on'] ? 'success' : 'neutral'">{{ $switch['on'] ? translate('on') : translate('off') }}</x-k.badge>
                        <code dir="ltr">{{ $switch['env'] }}</code>
                    </li>
                @endforeach
            </ol>
        </section>

        <div class="k-books__two">
            <div class="k-sheet">
                <form method="POST" action="{{ route('admin.accounting.odoo.settings') }}" id="odoo-address">
                    @csrf
                    <x-k.part :title="translate('odoo_where_the_instance_is')">
                        <x-k.line :label="translate('odoo_base_url')" for="base_url" :hint="translate('odoo_base_url_help')" required>
                            <input class="form-control" type="url" dir="ltr" id="base_url" name="base_url" required value="{{ old('base_url', $connection?->setting('base_url', '')) }}" placeholder="https://books.example.com">
                        </x-k.line>
                        <x-k.line :label="translate('odoo_database')" for="database" :hint="translate('odoo_database_help')">
                            <input class="form-control" type="text" dir="ltr" id="database" name="database" value="{{ old('database', $connection?->setting('database', '')) }}">
                        </x-k.line>
                        <x-k.line :label="translate('odoo_login')" for="login" :hint="translate('odoo_login_help')">
                            <input class="form-control" type="text" dir="ltr" id="login" name="login" value="{{ old('login', $connection?->setting('login', '')) }}">
                        </x-k.line>
                        <x-k.line :label="translate('odoo_company_id')" for="company_id" :hint="translate('odoo_company_id_help')">
                            <input class="form-control" type="number" min="1" id="company_id" name="company_id" value="{{ old('company_id', $connection?->setting('company_id', '')) }}">
                        </x-k.line>
                        @if ($companies !== [])
                            {{-- Which of OUR selling companies keeps its books here (H2-06, H2-10). A company that has no connection yet
                                 gets one of its own when this is saved: one company, one set of books, and an entry of one company is never
                                 posted into another's journal. Offered only while legal entities are switched on and registered, which is
                                 no installation today -- so the form reads exactly as it did. --}}
                            <x-k.line :label="translate('odoo_selling_company')" for="legal_entity_id" :hint="translate('odoo_selling_company_help')">
                                <select class="form-select" id="legal_entity_id" name="legal_entity_id">
                                    @if ($mayKeepThePlatformWideBooks)
                                        <option value="">{{ translate('odoo_the_platform_wide_books') }}</option>
                                    @endif
                                    @foreach ($companies as $company)
                                        <option value="{{ $company->id }}" @selected((int) old('legal_entity_id', $sellingCompany?->id ?? $books['entity'] ?? null) === (int) $company->id)>{{ $company->legal_name }} ({{ $company->country }})</option>
                                    @endforeach
                                </select>
                            </x-k.line>
                        @endif
                    </x-k.part>
                    <x-k.step-up id="odoo-connection" action="credential_change" />
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
                </form>
                <form method="POST" action="{{ route('admin.accounting.odoo.key', $books) }}" id="odoo-key-part">
                    @csrf
                    <x-k.part :title="translate('odoo_api_key')" :lead="translate('odoo_api_key_help')">
                        <x-k.line :label="translate('odoo_api_key')" for="api_key" :hint="translate('odoo_api_key_write_only')" required>
                            {{-- Blank on every load: a stored secret is never sent back to a screen. --}}
                            <input class="form-control" type="password" dir="ltr" id="api_key" name="api_key" autocomplete="new-password" required placeholder="{{ $hasKey ? '••••••••' : '' }}">
                            @if ($hasKey)<span class="k-books__kept"><x-k.icon name="key" :size="15" />{{ translate('odoo_a_key_is_stored') }}</span>@endif
                        </x-k.line>
                    </x-k.part>
                    <x-k.step-up id="odoo-key" action="credential_change" />
                    <button class="k-btn k-btn--primary" type="submit">{{ translate($hasKey ? 'odoo_replace_the_key' : 'save') }}</button>
                </form>
            </div>

            <aside class="k-turned" id="odoo-answer" aria-labelledby="k-turned-name">
                <h2 id="k-turned-name">{{ translate('odoo_what_the_instance_turned_out_to_be') }}</h2>
                <dl>
                    <dt>{{ translate('odoo_transport') }}</dt><dd>{{ translate($transport->labelKey()) }}</dd>
                    <dt>{{ translate('odoo_server_version') }}</dt><dd>{{ $serverVersion ?: translate('not_read_yet') }}</dd>
                </dl>
                @if ($transport->isDeprecatedUpstream())
                    <p class="is-warned">{{ translate('odoo_transport_deprecated_note') }}</p>
                @endif
                <form method="POST" action="{{ route('admin.accounting.odoo.test', $books) }}">
                    @csrf
                    <button class="k-btn k-btn--secondary k-btn--block" type="submit"><x-k.icon name="pulse" :size="17" />{{ translate('odoo_test_the_connection') }}</button>
                    <p>{{ translate('odoo_test_reads_only') }}</p>
                </form>
                @if ($readiness !== [])
                    <h3>{{ translate('odoo_not_ready_for') }}</h3>
                    <ul>
                        @foreach ($readiness as $code)
                            {{-- Shown as it came: a code this version does not know must not be handed to translate(), which would write it into the language files. --}}
                            <li><code dir="ltr">{{ $code }}</code></li>
                        @endforeach
                    </ul>
                @endif
            </aside>
        </div>
    </div>
@endsection
