@extends('layouts.admin.app')

@use('App\Enums\Expenses\ExpenseCategory')
@use('App\Enums\Expenses\ExpenseNature')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Services\Odoo\Expenses\ExpenseFilters')
@use('App\Services\Storefront\StorefrontChoice')

@section('title', translate('shop_expenses'))

@section('content')
    <x-k.area name="expenses" script />
    @php
        $kept = $filters->parameters();
        $address = static fn (array $other): string => route('admin.odoo.expenses.index', array_filter($other + $kept, static fn (mixed $value): bool => $value !== null));
        $isFirst = $expenses->isEmpty() && !$filters->isNarrowed();
        $waiting = [
            ['view' => ExpenseFilters::WAITING, 'icon' => 'clock'], ['view' => ExpenseFilters::OVERDUE, 'icon' => 'alert'],
            ['view' => ExpenseFilters::ALIKE, 'icon' => 'copy'], ['view' => ExpenseFilters::WITHOUT_PAPER, 'icon' => 'file'],
        ];
    @endphp
    <div class="content container-fluid k-exp">
        <x-k.page-header :title="translate('shop_expenses')" :subtitle="translate('shop_expenses_subtitle')">
            <x-slot:actions>
                <a class="k-btn k-btn--primary k-exp__full" href="{{ route('admin.odoo.expenses.create') }}"><x-k.icon name="plus" :size="16" />{{ translate('add_an_expense') }}</a>
                <a class="k-btn k-btn--primary k-exp__thumb" href="{{ route('admin.odoo.expenses.quick') }}"><x-k.icon name="camera" :size="17" />{{ translate('photograph_a_bill') }}</a>
                @if ($seesAll)<a class="k-btn" href="{{ route('admin.odoo.expenses.report', array_filter(['country' => $filters->country])) }}"><x-k.icon name="chart" :size="16" />{{ translate('expense_report') }}</a>@endif
                <button type="button" class="k-btn" data-bs-toggle="modal" data-bs-target="#k-exp-file"><x-k.icon name="upload" :size="16" />{{ translate('read_from_a_file') }}</button>
            </x-slot:actions>
        </x-k.page-header>

        @if ($read = session('expenses_read'))
            <x-k.word :tone="$read['wrong'] === [] ? 'good' : 'warning'">
                <strong>{{ translate('expenses_written_from_the_file') }}: <span class="k-num">{{ $read['made'] }}</span></strong>
                @if ($read['there'] > 0)<p>{{ translate('expenses_that_were_there_already') }}: <span class="k-num">{{ $read['there'] }}</span></p>@endif
                @if ($read['wrong'] !== [])
                    <ul>
                        @foreach (array_slice($read['wrong'], 0, 20) as $wrong)
                            <li>{{ translate('line') }} <span class="k-num">{{ $wrong['line'] }}</span>: {{ strtr(translate($wrong['reason']), $wrong['named'] ?? []) }}</li>
                        @endforeach
                    </ul>
                @endif
            </x-k.word>
        @endif

        @if ($stage)
            <section class="k-pane k-night k-stage k-exp-stage" aria-label="{{ translate('expenses_of_the_month') }}">
                <div class="k-exp-stage__said">
                    @if (count($countries) > 1)
                        <nav class="k-segments" data-k-segments aria-label="{{ translate('company') }}">
                            @foreach ($countries as $country)
                                <a href="{{ $address(['country' => $country]) }}" @if ($country === $stage['country']) aria-current="true" @endif>{{ StorefrontChoice::nameOf(country: $country) }}</a>
                            @endforeach
                        </nav>
                    @endif
                    <h2>{{ translate('running_the_shop_cost_in') }} {{ dateForItsReaders($stage['month'], 'F Y') }}</h2>
                    <p class="k-exp-stage__sum"><b class="k-num">{{ CostFormat::amount($stage['cost'], $stage['currency']) }}</b></p>
                    <p class="k-exp-stage__before">{{ translate('the_month_before') }}: <span class="k-num">{{ CostFormat::amount($stage['before'], $stage['currency']) }}</span></p>
                </div>
                <dl class="k-exp-stage__beside">
                    <div><dt>{{ translate('still_to_be_paid') }}</dt>
                        @forelse ($stage['open'] as $currency => $sum)<dd class="k-num">{{ CostFormat::amount($sum, $currency) }}</dd>@empty<dd>{{ translate('nothing') }}</dd>@endforelse</div>
                    <div class="is-waiting"><dt>{{ translate('waits_and_is_not_counted_yet') }}</dt><dd class="k-num">{{ CostFormat::amount($stage['waiting'], $stage['currency']) }}</dd></div>
                    <div class="is-nobodys"><dt>{{ translate('nobody_was_given_to_bear_it') }}</dt><dd class="k-num">{{ CostFormat::amount($stage['undivided'], $stage['currency']) }}</dd></div>
                </dl>
                @include('admin-views.odoo.expenses.partials._strip', ['parts' => $stage['by_category']])
                @if ($stage['unknown_rate'] > 0)<p class="k-exp-stage__note"><x-k.icon name="info" :size="15" />{{ translate('expenses_without_a_known_rate') }}: <span class="k-num">{{ $stage['unknown_rate'] }}</span></p>@endif
            </section>
        @endif

        <nav class="k-exp-waits" aria-label="{{ translate('what_waits_for_a_hand') }}">
            @foreach ($waiting as $wait)
                <a href="{{ $address(['view' => $wait['view']]) }}" @class(['is-none' => $counts[$wait['view']] === 0]) @if ($filters->view === $wait['view']) aria-current="true" @endif>
                    <x-k.icon :name="$wait['icon']" :size="18" /><b class="k-num">{{ number_format($counts[$wait['view']]) }}</b><span>{{ translate('expense_view_' . $wait['view']) }}</span>
                </a>
            @endforeach
        </nav>

        @if ($isFirst)
            <x-k.empty scene="receipt" :title="translate('no_expenses_yet')" :text="translate('no_expenses_yet_help')">
                <x-slot:action><a class="k-btn k-btn--primary" href="{{ route('admin.odoo.expenses.create') }}">{{ translate('add_an_expense') }}</a></x-slot:action>
            </x-k.empty>
        @else
            <x-k.data-view :title="translate('all_expenses')" :count="number_format($expenses->total())" search-name="q" :search-value="$filters->search ?? ''" :search-placeholder="translate('payee_number_or_word')">
                <x-slot:tabs>
                    @foreach (ExpenseFilters::VIEWS as $view)
                        @if ($view === $filters->view || $counts[$view] > 0 || $view === ExpenseFilters::ALL)
                            <a class="k-tab" href="{{ $address(['view' => $view === ExpenseFilters::ALL ? null : $view]) }}" aria-selected="{{ $filters->view === $view ? 'true' : 'false' }}">{{ translate('expense_view_' . $view) }}<span class="k-tab__count k-num">{{ number_format($counts[$view]) }}</span></a>
                        @endif
                    @endforeach
                </x-slot:tabs>
                <x-slot:actions>
                    <form method="GET" action="{{ route('admin.odoo.expenses.index') }}" class="k-exp-ask">
                        @foreach (array_diff_key($kept, array_flip(['category', 'nature', 'from', 'to', 'country'])) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                        <select class="k-pick" name="category" aria-label="{{ translate('expense_category') }}">
                            <option value="">{{ translate('expense_category') }}: {{ translate('all') }}</option>
                            @foreach (ExpenseCategory::cases() as $category)<option value="{{ $category->value }}" @selected($filters->category === $category)>{{ $category->label() }}</option>@endforeach
                        </select>
                        <select class="k-pick" name="nature" aria-label="{{ translate('what_it_is_to_the_books') }}">
                            <option value="">{{ translate('what_it_is_to_the_books') }}: {{ translate('all') }}</option>
                            @foreach (ExpenseNature::cases() as $nature)<option value="{{ $nature->value }}" @selected($filters->nature === $nature)>{{ $nature->label() }}</option>@endforeach
                        </select>
                        @if (count($countries) > 1)
                            <select class="k-pick" name="country" aria-label="{{ translate('company') }}">
                                <option value="">{{ translate('company') }}: {{ translate('all') }}</option>
                                @foreach ($countries as $country)<option value="{{ $country }}" @selected($filters->country === $country)>{{ StorefrontChoice::nameOf(country: $country) }}</option>@endforeach
                            </select>
                        @endif
                        @include('admin-views.operational-costs.partials._days', ['from' => $filters->from?->toDateString(), 'to' => $filters->to?->toDateString()])
                        <button class="k-btn" type="submit">{{ translate('filter') }}</button>
                        @if ($filters->isNarrowed())<a class="k-round" href="{{ route('admin.odoo.expenses.index') }}" aria-label="{{ translate('reset') }}" data-k-tip="{{ translate('reset') }}"><x-k.icon name="undo" :size="17" /></a>@endif
                        @if ($mayExport)<a class="k-round" href="{{ route('admin.odoo.expenses.export', $kept) }}" aria-label="{{ translate('export') }}" data-k-tip="{{ translate('export') }}"><x-k.icon name="download" :size="17" /></a>@endif
                    </form>
                </x-slot:actions>

                @if ($expenses->isEmpty())
                    <x-k.empty scene="search_none" :title="translate('nothing_here_matches_the_filters')" :text="translate('nothing_here_matches_the_filters_help')" />
                @else
                    <table class="k-table k-table--folds k-exp-rows">
                        <thead><tr><th>{{ translate('payee') }}</th><th>{{ translate('expense_category') }}</th><th>{{ translate('Date') }}</th><th>{{ translate('how_it_stands') }}</th><th class="k-table__num">{{ translate('amount') }}</th></tr></thead>
                        <tbody>
                        @foreach ($expenses as $expense)
                            <tr @class(['is-over' => !$expense->state->isStanding()])>
                                <td class="k-cell--grows">
                                    <a class="k-table__key" href="{{ route('admin.odoo.expenses.show', $expense->id) }}"><bdi>{{ $expense->party_name }}</bdi></a>
                                    <span class="k-table__under"><span class="k-num">{{ $expense->name() }}</span>@if ($expense->document_number) <bdi>{{ $expense->document_number }}</bdi>@endif
                                        @if (count($countries) > 1)<span>{{ StorefrontChoice::nameOf(country: $expense->country) }}</span>@endif</span>
                                </td>
                                <td data-k-name="{{ translate('expense_category') }}"><span class="k-exp-kind"><x-k.icon :name="$expense->category->icon()" :size="16" />{{ $expense->category->label() }}</span>
                                    @unless ($expense->nature->isRunningCost())<span class="k-table__under">{{ $expense->nature->label() }}</span>@endunless</td>
                                <td data-k-name="{{ translate('Date') }}"><time datetime="{{ $expense->issued_on->toDateString() }}">{{ dateForItsReaders($expense->issued_on, 'j M Y') }}</time>
                                    @if ($expense->isOverdue())<span class="k-table__under is-late">{{ translate('was_due_on') }} {{ dateForItsReaders($expense->due_on, 'j M') }}</span>@endif</td>
                                <td data-k-name="{{ translate('how_it_stands') }}">
                                    <span class="k-exp-marks">
                                        <x-k.badge :tone="$expense->state->tone()">{{ $expense->state->label() }}</x-k.badge>
                                        @if (in_array($expense->id, $mayDecide, true))<a class="k-exp-mine" href="{{ route('admin.odoo.expenses.show', $expense->id) }}">{{ translate('waits_for_you') }}</a>@endif
                                        @if ($expense->likeness->value === 'possible')<x-k.badge tone="warning">{{ translate('may_be_a_second_one') }}</x-k.badge>@endif
                                        @if ($expense->papers_count === 0)<span class="k-exp-bare"><x-k.icon name="file" :size="14" />{{ translate('no_paper') }}</span>@endif
                                    </span>
                                </td>
                                <td class="k-table__num" data-k-name="{{ translate('amount') }}"><b class="k-num">{{ CostFormat::amount($expense->total, $expense->currency) }}</b>
                                    <span class="k-table__under">{{ $expense->payment_state->value === 'partial' ? translate('paid_in_part_still_open') : $expense->payment_state->label() }}@if ($expense->payment_state->value === 'partial'): <span class="k-num">{{ CostFormat::amount($expense->open_amount, $expense->currency) }}</span>@endif</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
                @if ($expenses->hasPages())
                    <x-slot:pager>{{ $expenses->links() }}</x-slot:pager>
                @endif
            </x-k.data-view>
        @endif

        @if ($hasContracts && $seesAll || $maySettle)
            <p class="k-exp-ways">
                @if ($hasContracts && $seesAll)<a class="k-btn k-btn--ghost" href="{{ route('admin.odoo.expenses.contracts.index') }}"><x-k.icon name="repeat" :size="16" />{{ translate('expenses_that_come_back') }}</a>@endif
                @if ($maySettle)<a class="k-btn k-btn--ghost" href="{{ route('admin.odoo.expenses.settings.index') }}"><x-k.icon name="sliders" :size="16" />{{ translate('rules_and_budgets') }}</a>@endif
            </p>
        @endif

        <x-k.dialog id="k-exp-file" :title="translate('read_from_a_file')" :lead="translate('read_from_a_file_help')">
            <form method="POST" action="{{ route('admin.odoo.expenses.import') }}" enctype="multipart/form-data">@csrf
                <x-k.field :label="translate('the_file')" for="k-exp-csv" required><input class="k-input" type="file" id="k-exp-csv" name="file" data-picture="expense_sheet" accept=".csv,text/csv" required></x-k.field>
                <x-media-guide for="expense_sheet" />
                <p class="k-exp-ways"><button class="k-btn k-btn--primary" type="submit">{{ translate('read_the_file') }}</button>
                    <a class="k-btn" href="{{ route('admin.odoo.expenses.import.template') }}"><x-k.icon name="download" :size="16" />{{ translate('an_empty_file_to_fill_in') }}</a></p>
            </form>
        </x-k.dialog>
    </div>
@endsection
