@extends('layouts.admin.app')

@section('title', translate('Odoo_Account_Mapping'))

@php
    // Their accounts and journals by the number Odoo gave them, so that a thread ends at a name.
    $accountOf = collect($chart['accounts'])->keyBy('id');
    $journalOf = collect($chart['journals'])->keyBy('id');
    $canMap = $chart['accounts'] !== [];
    $loose = collect($facts)->filter(fn (array $fact): bool => ($mappings[$fact['kind'] . ':' . $fact['code']] ?? collect())->isEmpty());
    $tied = collect($facts)->filter(fn (array $fact): bool => ($mappings[$fact['kind'] . ':' . $fact['code']] ?? collect())->contains(fn ($row): bool => $row->isApproved()))->count();
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Odoo_Account_Mapping')">
            <x-slot:actions>
                @if ($canMap)<button type="button" class="k-btn k-btn--primary" data-bs-toggle="modal" data-bs-target="#odoo-map-a-fact"><x-k.icon name="link" :size="16" />{{ translate('odoo_map_a_fact') }}</button>@endif
                <form method="POST" action="{{ route('admin.accounting.odoo.mapping.read', $books) }}">
                    @csrf
                    <button class="k-btn k-btn--secondary" type="submit" @disabled($connection === null)><x-k.icon name="refresh" :size="16" />{{ translate('odoo_read_the_chart') }}</button>
                </form>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.accounting.odoo._books-menu')

        <section class="k-pane k-night k-stage k-loom" aria-labelledby="k-loom-name">
            <x-k.scene :name="$tied > 0 ? 'rings' : 'rings_apart'" :height="104" />
            <div>
                <h2 id="k-loom-name">{{ rtrim(translate('odoo_mapping_subtitle'), '.') }}</h2>
                <p>{{ translate('tied_facts') }}: <b class="k-num">{{ $tied }}</b> {{ translate('of') }} <b class="k-num">{{ count($facts) }}</b></p>
                @if ($chart['read_at'])
                    <p>{{ translate('odoo_chart_read_at') }}: {{ dateForItsReaders($chart['read_at'], 'j M Y, H:i') }}</p>
                    <p class="k-loom__read">@foreach (['odoo_accounts_read' => 'accounts', 'odoo_journals_read' => 'journals', 'odoo_taxes_read' => 'taxes'] as $word => $list)<span>{{ translate($word) }}: <span class="k-num">{{ count($chart[$list]) }}</span></span>@endforeach</p>
                @else
                    <p>{{ translate('odoo_chart_not_read_yet') }}</p>
                @endif
                <small>{{ translate('odoo_the_chart_as_read_help') }}</small>
                @if ($companyId < 1)<p class="is-warned"><x-k.icon name="alert" :size="16" />{{ translate('odoo_choose_a_company_first_help') }} <a href="{{ route('admin.accounting.odoo.index', $books) }}#company_id">{{ translate('odoo_choose_a_company_first') }}</a></p>@endif
            </div>
        </section>

        <section class="k-part" aria-labelledby="k-threads-name">
            <header class="k-part__head"><h2 class="k-part__title" id="k-threads-name">{{ translate('odoo_what_each_fact_means') }}</h2><p class="k-part__lead">{{ translate('odoo_what_each_fact_means_help') }}</p></header>
            @if ($loose->count() < count($facts))
            <div class="k-threads">
                <div class="k-threads__heads" aria-hidden="true"><b>{{ translate('odoo_our_fact') }}</b><i></i><b>{{ translate('odoo_account') }}</b></div>
                <ul>
                    @foreach ($facts as $fact)
                        @php $rows = $mappings[$fact['kind'] . ':' . $fact['code']] ?? collect(); @endphp
                        @continue ($rows->isEmpty())
                        <li>
                            <div class="k-threads__ours" title="{{ $fact['code'] }}"><b>{{ $fact['label'] }}</b>@if ($fact['kind'] === \App\Models\OdooAccountMapping::KIND_COUNTERPART)<small>{{ translate('odoo_fact_kind_counterpart') }}</small>@endif</div>
                            <div class="k-threads__ends">
                                @foreach ($rows as $row)
                                    <div @class(['k-threads__end', 'is-tied' => $row->isApproved()])>
                                        <i aria-hidden="true"></i>
                                        <div class="k-threads__theirs">
                                            <b><bdi>{{ trim(($row->odoo_account_code ?: ($accountOf[$row->odoo_account_id]['code'] ?? $row->odoo_account_id)) . ' ' . ($accountOf[$row->odoo_account_id]['name'] ?? '')) }}</bdi></b>
                                            <small>{{ translate('odoo_journal') }}: {{ $row->odoo_journal_code ?: ($journalOf[$row->odoo_journal_id]['name'] ?? $row->odoo_journal_id) }}</small>
                                            <small class="k-threads__where"><span>{{ $row->sales_channel === '' ? translate('odoo_every_channel') : $row->sales_channel }}</span><span>{{ $row->currency === '' ? translate('odoo_every_currency') : $row->currency }}</span>@isset($companyOfARow[$row->id])<span>{{ $companyOfARow[$row->id] }}</span>@endisset</small>
                                        </div>
                                        <x-k.badge :tone="$row->isApproved() ? 'success' : 'warning'">{{ translate($row->isApproved() ? 'odoo_approved' : 'odoo_awaiting_approval') }}</x-k.badge>
                                        <form method="POST" action="{{ route($row->isApproved() ? 'admin.accounting.odoo.mapping.unapprove' : 'admin.accounting.odoo.mapping.approve', $row->id) }}">
                                            @csrf
                                            <button class="k-btn {{ $row->isApproved() ? 'k-btn--ghost' : 'k-btn--primary' }} k-btn--sm" type="submit">{{ translate($row->isApproved() ? 'odoo_withdraw_approval' : 'approve') }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.accounting.odoo.mapping.destroy', $row->id) }}">
                                            @csrf @method('DELETE')
                                            <button class="k-round k-round--small" type="submit" title="{{ translate('remove') }}" aria-label="{{ translate('remove') }}: {{ $fact['label'] }}"><x-k.icon name="trash" :size="16" /></button>
                                        </form>
                                    </div>
                                @endforeach
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
            @endif
            @if ($loose->isNotEmpty())
                <div class="k-loose">
                    <h3>{{ translate('facts_without_an_account') }}: <span class="k-num">{{ $loose->count() }}</span></h3>
                    <p>{{ translate('odoo_not_mapped_nothing_posts') }}</p>
                    <ul>
                        @foreach ($loose as $fact)
                            <li title="{{ $fact['code'] }}"><i aria-hidden="true"></i><span>{{ $fact['label'] }}@if ($fact['kind'] === \App\Models\OdooAccountMapping::KIND_COUNTERPART)<small>{{ translate('odoo_fact_kind_counterpart') }}</small>@endif</span>
                                @if ($canMap)<button type="button" class="k-round k-round--small" data-bs-toggle="modal" data-bs-target="#odoo-map-a-fact" data-k-ties="{{ $fact['code'] }}" title="{{ translate('odoo_map_a_fact') }}" aria-label="{{ translate('odoo_map_a_fact') }}: {{ $fact['label'] }}"><x-k.icon name="link" :size="16" /></button>@endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    </div>

    @if ($chart['accounts'] !== [])
        <x-k.dialog id="odoo-map-a-fact" size="wide" :title="translate('odoo_map_a_fact')" :lead="translate('odoo_saving_is_not_approving')" scene="rings">
            <form method="POST" action="{{ route('admin.accounting.odoo.mapping.store', $books) }}" data-k-tie>
                @csrf
                <div class="modal-body">
                    <div class="k-fields">
                        <x-k.field :label="translate('odoo_our_fact')" for="fact_code" required>
                            <select class="form-control" id="fact_code" name="fact_code" required>
                                @foreach ($facts as $fact)
                                    <option value="{{ $fact['code'] }}" data-kind="{{ $fact['kind'] }}">{{ $fact['label'] }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                        <x-k.field :label="translate('odoo_fact_kind')" for="fact_kind" required>
                            <select class="form-control" id="fact_kind" name="fact_kind" required>
                                <option value="cost_component">{{ translate('odoo_fact_kind_cost_component') }}</option>
                                <option value="counterpart">{{ translate('odoo_fact_kind_counterpart') }}</option>
                            </select>
                        </x-k.field>
                        <x-k.field :label="translate('odoo_account')" for="odoo_account_id" required>
                            <select class="form-control" id="odoo_account_id" name="odoo_account_id" required>
                                @foreach ($chart['accounts'] as $account)
                                    <option value="{{ $account['id'] }}">{{ sideBySide([$account['code'] ?? null, $account['name'] ?? null]) }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                        <x-k.field :label="translate('odoo_journal')" for="odoo_journal_id" required>
                            <select class="form-control" id="odoo_journal_id" name="odoo_journal_id" required>
                                @foreach ($chart['journals'] as $journal)
                                    <option value="{{ $journal['id'] }}">{{ sideBySide([$journal['code'] ?? null, $journal['name'] ?? null]) }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                        <x-k.field :label="translate('odoo_tax')" for="odoo_tax_id" :hint="translate('odoo_optional')">
                            <select class="form-control" id="odoo_tax_id" name="odoo_tax_id">
                                <option value="">{{ translate('none') }}</option>
                                @foreach ($chart['taxes'] as $tax)
                                    <option value="{{ $tax['id'] }}">{{ $tax['name'] ?? '' }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                        <x-k.field :label="translate('odoo_cost_centre')" for="odoo_analytic_account_id" :hint="translate('odoo_optional')">
                            <select class="form-control" id="odoo_analytic_account_id" name="odoo_analytic_account_id">
                                <option value="">{{ translate('none') }}</option>
                                @foreach ($chart['analytic'] as $analytic)
                                    <option value="{{ $analytic['id'] }}">{{ $analytic['name'] ?? '' }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                        <x-k.field :label="translate('odoo_narrow_to_channel')" for="sales_channel" :hint="translate('odoo_leave_empty_for_every_channel')">
                            <input class="form-control" type="text" id="sales_channel" name="sales_channel" maxlength="24">
                        </x-k.field>
                        <x-k.field :label="translate('odoo_narrow_to_currency')" for="currency" :hint="translate('odoo_leave_empty_for_every_currency')">
                            <input class="form-control" type="text" id="currency" name="currency" maxlength="8">
                        </x-k.field>
                    </div>
                </div>
                <footer class="modal-footer">
                    <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
                </footer>
            </form>
        </x-k.dialog>
    @endif
@endsection
