<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeStatementsToStaffCountries;
use App\Http\Requests\Admin\Settlements\SourceRequest;
use App\Http\Requests\Admin\Settlements\StatementFileRequest;
use App\Models\ChannelBankAccount;
use App\Models\ChannelPayout;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementLine;
use App\Models\ChannelStatementSource;
use App\Models\SalesChannelAccount;
use App\Services\Odoo\Channels\Bank\WhereAPayoutStands;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\FeesOfAStatement;
use App\Services\Odoo\Channels\FiguresOfStatements;
use App\Services\Odoo\Channels\HowASourceIsReached;
use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\Odoo\Channels\Odoo\DocumentsOfASettlement;
use App\Services\Odoo\Channels\Statements\FilesInWaiting;
use App\Services\Odoo\Channels\Statements\PayoutBook;
use App\Services\Odoo\Channels\Statements\SourcesOfStatements;
use App\Services\Odoo\Channels\Statements\StatementBook;
use App\Services\Odoo\Channels\Statements\StatementReader;
use App\Services\Odoo\Channels\Statements\StatementsFromTheInterface;
use App\Services\Odoo\Channels\Statements\StatementTemplates;
use App\Services\Odoo\Channels\Statements\WhatAFileNeeds;
use App\Services\Odoo\Channels\WhereASettlementStands;
use App\Services\OperationalCosts\Support\Money;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** What marketplaces, gateways and carriers owe: their statements, what they announced to pay, and what the bank shows of it. It compares and writes down; it pays nobody. */use Symfony\Component\HttpFoundation\StreamedResponse;

class SettlementController extends Controller
{
    private const A_PAGE = 50;

    private const STATEMENTS_SHOWN = 20;

    public function __construct(private readonly ChannelMoney $switches, private readonly FiguresOfStatements $figures)
    {
        $this->middleware(ScopeStatementsToStaffCountries::class);
    }

    public function index(SourcesOfStatements $sources, HowASourceIsReached $reached, StatementTemplates $templates): View
    {
        abort_unless($this->switches->keepsStatements(), 404);
        $all = $sources->all();
        $figures = $this->figures->ofAll($statements = ChannelStatement::query()->inForce()->get());

        return view('admin-views.odoo.channels.index', [
            'sources' => $all,
            'reached' => $reached->of($all),
            'open' => $statements->groupBy('source_id')->map(fn (Collection $of): array => [
                'owed' => $this->figures->owedOver(statements: $of, figures: $figures),
                'held' => Money::sum($of->map(static fn (ChannelStatement $statement): Money => $figures[$statement->id]->held())),
                'to_decide' => $of->sum(static fn (ChannelStatement $statement): int => $figures[$statement->id]->canBeApproved() ? 0 : 1),
            ]),
            'templates' => $templates->toChooseFrom(),
            'accounts' => SalesChannelAccount::query()->orderBy('name')->get(),
            'bankAccounts' => ChannelBankAccount::query()->orderBy('name')->get(),
            'countries' => $this->switches->countriesToChooseFrom(),
            'readsTheBank' => $this->switches->readsTheBank(),
        ]);
    }

    public function open(SourceRequest $request, SourcesOfStatements $sources): RedirectResponse
    {
        try {
            $source = $sources->open(told: $request->validated(), by: auth('admin')->id());
        } catch (NotTaken $refusal) {
            return back()->withInput()->withErrors(['name' => $refusal->getMessage()]);
        }

        return redirect()->route('admin.accounting.odoo.settlements.source', $source->id);
    }

    public function source(string $source, HowASourceIsReached $reached, StatementTemplates $templates, WhereASettlementStands $stands, WhereAPayoutStands $payoutsStand, StatementsFromTheInterface $interface): View
    {
        $source = $this->sourceOf($source);
        $statements = $source->statements()->inForce()->with('payoutParts.payout.source')->orderByDesc('period_until')->orderByDesc('id')->paginate(self::STATEMENTS_SHOWN);
        $figures = $this->figures->ofAll($statements->getCollection());
        $payouts = ChannelPayout::query()->inForce()->where('source_id', $source->id)->with('source')->latest('announced_on')->latest('id')->limit(self::STATEMENTS_SHOWN)->get();

        return view('admin-views.odoo.channels.source', [
            'source' => $source,
            'reached' => $reached->of(collect([$source]))[$source->id],
            'template' => $templates->of($source->template),
            'statements' => $statements,
            'figures' => $figures,
            'states' => $statements->getCollection()->mapWithKeys(static fn (ChannelStatement $statement): array => [$statement->id => $stands->of(figures: $figures[$statement->id], payouts: $statement->payoutParts->pluck('payout'))]),
            'payouts' => $payouts,
            'payoutStates' => $payoutsStand->of($payouts),
            'waiting' => $interface->waiting($source),
            'bankAccounts' => ChannelBankAccount::query()->where('currency', '!=', '')->orderBy('name')->get()->where('legal_entity_id', $source->legal_entity_id),
        ]);
    }

    /** What the file must hold, for a person to hand to the support of the channel. */
    public function needs(string $source, WhatAFileNeeds $needs, StatementTemplates $templates): View
    {
        $source = $this->sourceOf($source);

        return view('admin-views.odoo.channels.needs', ['source' => $source, 'template' => $templates->of($source->template)] + $needs->of($source));
    }

    public function example(string $source, WhatAFileNeeds $needs): StreamedResponse
    {
        $source = $this->sourceOf($source);
        $rows = $needs->example($source);

        return response()->streamDownload(static function () use ($rows): void {
            $sheet = fopen('php://output', 'wb');
            foreach ($rows as $row) {
                fputcsv($sheet, $row, escape: '');
            }
        }, $source->template . '-example.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function change(Request $request, string $source, SourcesOfStatements $sources): RedirectResponse
    {
        $source = $this->sourceOf($source);
        $told = $request->validate([
            'bank_account_id' => ['nullable', 'integer'],
            'days_to_arrive' => ['nullable', 'integer', 'between:0,120'],
            'costs_are_written' => ['nullable', Rule::in([StatementReader::COSTS_ABOVE_NOUGHT, StatementReader::COSTS_BELOW_NOUGHT])],
            'names' => ['nullable', 'array:' . implode(',', StatementFileRequest::FIELDS)],
            'names.*' => ['nullable', 'string', 'max:100'],
        ]);

        return $this->does(static fn () => $sources->change(source: $source, told: $told), translate('it_is_written_down'));
    }

    public function preview(StatementFileRequest $request, string $source, FilesInWaiting $waiting): RedirectResponse
    {
        $source = $this->sourceOf($source);
        $sheet = $request->file('sheet');
        $token = $waiting->put(source: $source->id, file: $sheet->getRealPath(), name: $sheet->getClientOriginalName(), told: $request->told(), by: auth('admin')->id());

        return redirect()->route('admin.accounting.odoo.settlements.look', [$source->id, $token]);
    }

    public function look(string $source, string $token, FilesInWaiting $waiting, StatementReader $reader, StatementTemplates $templates): View|RedirectResponse
    {
        $source = $this->sourceOf($source);
        try {
            $kept = $waiting->get(token: $token, source: $source->id, by: auth('admin')->id());
        } catch (NotTaken $refusal) {
            return redirect()->route('admin.accounting.odoo.settlements.source', $source->id)->withErrors(['sheet' => $refusal->getMessage()]);
        }

        return view('admin-views.odoo.channels.look', [
            'source' => $source,
            'token' => $token,
            'name' => $kept['name'],
            'told' => $kept['told'],
            'read' => $reader->read(source: $source, file: $kept['file'], told: $kept['told']),
            'template' => $templates->of($source->template),
        ]);
    }

    /** Reads the same file once more with what a person said about it. */
    public function again(StatementFileRequest $request, string $source, string $token, FilesInWaiting $waiting): RedirectResponse
    {
        $source = $this->sourceOf($source);
        try {
            $kept = $waiting->get(token: $token, source: $source->id, by: auth('admin')->id());
        } catch (NotTaken $refusal) {
            return redirect()->route('admin.accounting.odoo.settlements.source', $source->id)->withErrors(['sheet' => $refusal->getMessage()]);
        }
        $next = $waiting->put(source: $source->id, file: $kept['file'], name: $kept['name'], told: $request->told() + $kept['told'], by: auth('admin')->id());
        $waiting->forget($token);

        return redirect()->route('admin.accounting.odoo.settlements.look', [$source->id, $next]);
    }

    public function take(string $source, string $token, FilesInWaiting $waiting, StatementReader $reader, StatementBook $book, SourcesOfStatements $sources): RedirectResponse
    {
        $source = $this->sourceOf($source);
        try {
            $kept = $waiting->get(token: $token, source: $source->id, by: auth('admin')->id());
            $taken = $book->take(source: $source, file: $reader->read(source: $source, file: $kept['file'], told: $kept['told']), name: $kept['name'], by: auth('admin')->id());
        } catch (NotTaken $refusal) {
            return redirect()->route('admin.accounting.odoo.settlements.source', $source->id)->withErrors(['sheet' => $refusal->getMessage()]);
        }
        $waiting->forget($token);
        if (array_filter($kept['told']['names'] ?? []) !== []) {
            $sources->change(source: $source, told: ['names' => array_filter($kept['told']['names']) + ($source->names_of_columns ?? [])]);
        }
        ToastMagic::success(translate('it_is_written_down'));

        return count($taken) === 1
            ? redirect()->route('admin.accounting.odoo.settlements.statement', $taken[0]->id)
            : redirect()->route('admin.accounting.odoo.settlements.source', $source->id);
    }

    public function takeFromTheInterface(Request $request, string $source, StatementsFromTheInterface $interface): RedirectResponse
    {
        $source = $this->sourceOf($source);
        $number = $request->validate(['number' => ['required', 'string', 'max:120', Rule::in($interface->waiting($source))]])['number'];
        try {
            $statement = $interface->take(source: $source, number: $number, by: auth('admin')->id());
        } catch (NotTaken $refusal) {
            return back()->withErrors(['sheet' => $refusal->getMessage()]);
        }

        return redirect()->route('admin.accounting.odoo.settlements.statement', $statement->id);
    }

    public function statement(Request $request, string $statement, FeesOfAStatement $fees, WhereASettlementStands $stands, WhereAPayoutStands $payoutsStand, DocumentsOfASettlement $documents): View
    {
        $statement = $this->statementOf($statement);
        $figures = $this->figures->of($statement);
        $payouts = $statement->payoutParts()->with('payout.source')->get();
        $only = $request->query('show') === 'aside' ? 'aside' : MovementKind::tryFrom((string) $request->query('show'));

        return view('admin-views.odoo.channels.statement', [
            'statement' => $statement,
            'figures' => $figures,
            'state' => $stands->of(figures: $figures, payouts: $payouts->pluck('payout')),
            'fees' => $fees->of($statement),
            'parts' => $payouts,
            'payoutStates' => $payoutsStand->of($payouts->pluck('payout')),
            'documents' => $documents->of($statement),
            'aside' => $statement->lines()->inForce()->whereNull('kind')->selectRaw('label, COUNT(*) AS lines_of_it, SUM(amount) AS came_to')->groupBy('label')->orderBy('label')->get(),
            'doubtful' => $statement->lines()->inForce()->where('may_repeat', true)->orderBy('line')->limit(self::A_PAGE)->get(),
            'only' => $only,
            'lines' => $statement->lines()->inForce()->when($only === 'aside', static fn ($query) => $query->whereNull('kind'))->when($only instanceof MovementKind, static fn ($query) => $query->where('kind', $only->value))
                ->orderBy('line')->orderBy('id')->paginate(self::A_PAGE)->withQueryString(),
        ]);
    }

    public function decideKind(Request $request, string $statement, StatementBook $book): RedirectResponse
    {
        $statement = $this->statementOf($statement);
        $told = $request->validate(['label' => ['required', 'string', 'max:191'], 'kind' => ['required', Rule::enum(MovementKind::class)]]);
        $named = $book->decideKind(source: $statement->source, label: $told['label'], kind: MovementKind::from($told['kind']), by: auth('admin')->id());
        ToastMagic::success(translate('lines_with_a_name_now') . ': ' . number_format($named));

        return back();
    }

    public function decideRepeat(Request $request, string $line, StatementBook $book): RedirectResponse
    {
        abort_unless($this->switches->keepsStatements(), 404);
        $line = ChannelStatementLine::query()->inForce()->where('may_repeat', true)->with('statement')->findOrFail($line);
        $isTheSame = $request->validate(['is_the_same' => ['required', 'boolean']])['is_the_same'];

        return $this->does(static fn () => $book->decideRepeat(line: $line, isTheSame: (bool) $isTheSame, by: auth('admin')->id()), translate('it_is_written_down'));
    }

    public function approve(string $statement, StatementBook $book): RedirectResponse
    {
        $statement = $this->statementOf($statement);

        return $this->does(static fn () => $book->approve(statement: $statement, by: auth('admin')->id()), translate('this_statement_is_approved'));
    }

    public function takeBack(string $statement, StatementBook $book): RedirectResponse
    {
        $statement = $this->statementOf($statement);
        try {
            $book->takeBack($statement);
        } catch (NotTaken $refusal) {
            ToastMagic::warning($refusal->getMessage());

            return back();
        }
        ToastMagic::success(translate('this_statement_counts_no_more'));

        return redirect()->route('admin.accounting.odoo.settlements.source', $statement->source_id);
    }

    public function announce(Request $request, string $statement, PayoutBook $payouts): RedirectResponse
    {
        $statement = $this->statementOf($statement);
        $told = $request->validate([
            'reference' => ['required', 'string', 'max:191'],
            'amount' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:99999999999'],
            'part' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'lte:amount'],
            'on' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return $this->does(static fn () => $payouts->announce(source: $statement->source, reference: $told['reference'], amount: (string) $told['amount'], on: $told['on'] ?? null, parts: [$statement->id => (string) ($told['part'] ?? $told['amount'])], by: auth('admin')->id()), translate('it_is_written_down'));
    }

    /** Gives a part of a payout that is written down already to this statement too. */
    public function share(Request $request, string $statement, PayoutBook $payouts): RedirectResponse
    {
        $statement = $this->statementOf($statement);
        $told = $request->validate(['reference' => ['required', 'string', 'max:191'], 'amount' => ['required', 'numeric', 'decimal:0,3', 'gt:0']]);
        $payout = ChannelPayout::query()->inForce()->where('source_id', $statement->source_id)->where('reference', $told['reference'])->first();
        if ($payout === null) {
            return back()->withInput()->withErrors(['reference' => translate('no_payout_goes_by_this_reference')]);
        }

        return $this->does(static fn () => $payouts->giveTo(payout: $payout, statement: $statement, amount: (string) $told['amount']), translate('it_is_written_down'));
    }

    public function endPayout(Request $request, string $payout, PayoutBook $payouts): RedirectResponse
    {
        abort_unless($this->switches->keepsStatements(), 404);
        $payout = ChannelPayout::query()->inForce()->findOrFail($payout);
        $state = $request->validate(['state' => ['required', Rule::in(['failed', 'cancelled'])]])['state'];

        return $this->does(static fn () => $payouts->endAs(payout: $payout, state: $state), translate('it_is_written_down'));
    }

    private function sourceOf(string $id): ChannelStatementSource
    {
        abort_unless($this->switches->keepsStatements(), 404);

        return ChannelStatementSource::query()->with(['account', 'bankAccount'])->findOrFail($id);
    }

    private function statementOf(string $id): ChannelStatement
    {
        abort_unless($this->switches->keepsStatements(), 404);

        return ChannelStatement::query()->inForce()->with('source')->findOrFail($id);
    }

    private function does(callable $what, string $said): RedirectResponse
    {
        try {
            $what();
            ToastMagic::success($said);
        } catch (NotTaken $refusal) {
            ToastMagic::warning($refusal->getMessage());
        }

        return back();
    }
}
