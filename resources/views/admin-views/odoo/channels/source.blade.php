@php
    use App\Services\Odoo\Channels\InWords;
    use App\Services\Odoo\Channels\Statements\StatementReader;
@endphp
@extends('layouts.admin.app')

@section('title', $source->name)

@section('content')
    <x-k.area name="settlements" />
    <div class="content container-fluid k-settle">
        <x-k.page-header :title="$source->name" :subtitle="$template->inWords()" :back="route('admin.accounting.odoo.settlements.index')" :back-label="translate('what_the_channels_owe')">
            <x-slot:actions>
                <x-k.button icon="file" :href="route('admin.accounting.odoo.settlements.needs', $source->id)">{{ translate('what_the_file_needs') }}</x-k.button>
                <x-k.button icon="sliders" data-bs-toggle="modal" data-bs-target="#k-source-settings">{{ translate('settings') }}</x-k.button>
                <x-k.button variant="primary" icon="upload" data-k-make>{{ translate('bring_a_statement') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        <x-k.maker :open="$errors->any()">
            <form class="k-pane k-sheet k-settle__new" method="POST" action="{{ route('admin.accounting.odoo.settlements.preview', $source->id) }}" enctype="multipart/form-data">
                @csrf
                <div class="k-fields">
                    <x-k.field class="is-whole" :label="translate('file_of_the_statement')" for="k-paper-file" :error="$errors->first('sheet')" :hint="translate('you_see_what_it_holds_before_anything_is_written_down')" required>
                        <input class="form-control" type="file" data-picture="channel_statement" id="k-paper-file" name="sheet" accept=".csv,.xlsx" required>
                        <x-media-guide for="channel_statement" />
                    </x-k.field>
                    @include('admin-views.odoo.channels._file-fields', ['told' => [], 'names' => $source->names_of_columns ?? []])
                </div>
                <button class="k-btn k-btn--primary" type="submit">{{ translate('look_at_it_first') }}</button>
            </form>
        </x-k.maker>

        <p class="k-settle__line">
            <x-k.badge :tone="$reached['state'] === 'connected' ? 'success' : 'neutral'">{{ translate('money_reach_' . $reached['state']) }}</x-k.badge>
            {{ translate('money_reach_' . $reached['state'] . '_means') }}
            @if ($template->checkedOn === null)<span class="k-muted">{{ translate('the_columns_of_this_template_were_not_compared_with_a_real_file_yet') }}</span>@endif
        </p>

        @if ($waiting !== [])
            <section class="k-settle__waiting">
                <h2 class="k-title">{{ translate('settlements_the_interface_brought') }}</h2>
                @foreach ($waiting as $number)
                    <form method="POST" action="{{ route('admin.accounting.odoo.settlements.from-interface', $source->id) }}">
                        @csrf
                        <input type="hidden" name="number" value="{{ $number }}">
                        <bdi class="k-num">{{ $number }}</bdi>
                        <button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('make_its_statement') }}</button>
                    </form>
                @endforeach
            </section>
        @endif

        <div class="k-settle__sides">
            <section>
                <h2 class="k-title">{{ translate('statements') }}</h2>
                @forelse ($statements as $statement)
                    @php $of = $figures[$statement->id]; $state = $states[$statement->id]; @endphp
                    <a class="k-settle__statement" href="{{ route('admin.accounting.odoo.settlements.statement', $statement->id) }}">
                        <span class="k-settle__who"><b><bdi>{{ $statement->number }}</bdi></b><small>{{ dateForItsReaders($statement->period_from, 'j M') }} – {{ dateForItsReaders($statement->period_until, 'j M Y') }}</small></span>
                        <span class="k-settle__owes"><b class="k-num" dir="ltr">{{ amountWithCode($of->payable()->toStorage(), $statement->currency) }}</b><small>{{ translate('owed_by_the_statement') }}</small></span>
                        <span class="k-settle__owes"><b class="k-num" dir="ltr">{{ $of->open() === null ? '—' : amountWithCode($of->open()->toStorage(), $statement->currency) }}</b><small>{{ translate('still_open') }}</small></span>
                        <x-k.badge :tone="InWords::toneOf($state)">{{ InWords::state($state) }}</x-k.badge>
                    </a>
                @empty
                    <x-k.empty scene="rings" :title="translate('no_statement_yet_so_nothing_is_known')" />
                @endforelse
                {{ $statements->links() }}
            </section>
            <aside>
                <h2 class="k-title">{{ translate('payouts_it_announced') }}</h2>
                @forelse ($payouts as $payout)
                    @php $stands = $payoutStates[$payout->id]; @endphp
                    <div class="k-settle__payout">
                        <b><bdi>{{ $payout->reference }}</bdi></b>
                        <span class="k-num" dir="ltr">{{ amountWithCode($payout->amount, $payout->currency) }}</span>
                        <small>{{ $payout->state === 'announced' ? InWords::state($stands['state']) : translate('money_payout_' . $payout->state) }}@if ($stands['is_late']) <b class="is-asking">{{ translate('it_is_late') }}</b>@endif</small>
                        <small>{{ dateForItsReaders($payout->announced_on, 'j M Y') }}</small>
                    </div>
                @empty
                    <p class="k-muted">{{ translate('none_was_written_down_yet') }}</p>
                @endforelse
            </aside>
        </div>

        <x-k.dialog id="k-source-settings" size="narrow" :title="translate('settings')" :of="$source->name">
            <form method="POST" action="{{ route('admin.accounting.odoo.settlements.change', $source->id) }}">
                @csrf
                <div class="modal-body k-fields">
                    <x-k.field class="is-whole" :label="translate('it_pays_into')" for="k-source-bank">
                        <select class="form-select" id="k-source-bank" name="bank_account_id">
                            <option value="">{{ translate('not_chosen_yet') }}</option>
                            @foreach ($bankAccounts as $account)
                                <option value="{{ $account->id }}" @selected($source->bank_account_id === $account->id)>{{ $account->name }} {{ $account->ending }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field class="is-whole" :label="translate('days_until_a_payout_arrives')" for="k-source-days">
                        <input class="form-control" type="number" min="0" max="120" id="k-source-days" name="days_to_arrive" value="{{ $source->days_to_arrive }}" dir="ltr">
                    </x-k.field>
                    <x-k.field class="is-whole" :label="translate('how_it_writes_what_it_takes')" for="k-source-signs">
                        <select class="form-select" id="k-source-signs" name="costs_are_written">
                            <option value="">{{ translate('the_file_shows_it') }}</option>
                            <option value="{{ StatementReader::COSTS_BELOW_NOUGHT }}" @selected($source->costs_are_written === StatementReader::COSTS_BELOW_NOUGHT)>{{ translate('with_a_minus') }}</option>
                            <option value="{{ StatementReader::COSTS_ABOVE_NOUGHT }}" @selected($source->costs_are_written === StatementReader::COSTS_ABOVE_NOUGHT)>{{ translate('without_a_minus') }}</option>
                        </select>
                    </x-k.field>
                </div>
                <div class="modal-footer">
                    <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
                </div>
            </form>
        </x-k.dialog>
    </div>
@endsection
