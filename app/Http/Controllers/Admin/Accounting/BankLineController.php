<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeStatementsToStaffCountries;
use App\Http\Requests\Admin\Settlements\BankFileRequest;
use App\Models\ChannelBankAccount;
use App\Models\ChannelBankLine;
use App\Models\ChannelBankUse;
use App\Models\ChannelPayout;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementFile;
use App\Services\Odoo\Channels\Bank\BankBook;
use App\Services\Odoo\Channels\Bank\TransfersOfCarriers;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\NotTaken;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The lines of the bank, and what each paid. */
class BankLineController extends Controller
{
    private const A_PAGE = 30;

    /** How the page names a transfer of a shipping company beside the payouts. */
    private const OF_A_CARRIER = 'transfer-';

    public function __construct(private readonly ChannelMoney $switches, private readonly BankBook $book)
    {
        $this->middleware(ScopeStatementsToStaffCountries::class);
    }

    public function index(): View
    {
        $this->isOpen();
        $accounts = ChannelBankAccount::query()->orderBy('name')->get();

        return view('admin-views.odoo.channels.bank', [
            'accounts' => $accounts,
            'read' => ChannelStatementFile::query()->inForce()->where('what', 'bank')->whereIn('bank_account_id', $accounts->pluck('id'))->selectRaw('bank_account_id, MAX(period_until) AS until')->groupBy('bank_account_id')->pluck('until', 'bank_account_id'),
            'countries' => $this->switches->countriesToChooseFrom(),
        ]);
    }

    public function open(Request $request): RedirectResponse
    {
        $this->isOpen();
        $told = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'ending' => ['nullable', 'string', 'alpha_num:ascii', 'max:4'],
            'storefront_country' => ['required', 'string', Rule::in($this->switches->countriesToChooseFrom())],
            'currency' => ['required', 'string', 'alpha', 'size:3'],
        ]);
        try {
            $account = $this->book->open(told: $told, by: auth('admin')->id());
        } catch (NotTaken $refusal) {
            return back()->withInput()->withErrors(['currency' => $refusal->getMessage()]);
        }

        return redirect()->route('admin.accounting.odoo.settlements.bank.account', $account->id);
    }

    public function account(Request $request, string $account, TransfersOfCarriers $transfers): View
    {
        $this->isOpen();
        $account = ChannelBankAccount::query()->findOrFail($account);
        $lines = $account->lines()->inForce()->with(['uses' => static fn ($uses) => $uses->standing()->with(['payout', 'carrierTransfer']), 'account'])->orderByDesc('booked_on')->orderByDesc('id')->paginate(self::A_PAGE);
        $chosen = $request->filled('line') ? $account->lines()->inForce()->with('account')->findOrFail((int) $request->query('line')) : null;

        return view('admin-views.odoo.channels.bank-account', [
            'account' => $account,
            'files' => ChannelStatementFile::query()->inForce()->where('bank_account_id', $account->id)->latest('id')->limit(10)->get(),
            'lines' => $lines,
            'left' => $lines->getCollection()->mapWithKeys(fn (ChannelBankLine $line): array => [$line->id => $this->book->leftOf($line)]),
            'chosen' => $chosen,
            'chosenLeft' => $chosen === null ? null : $this->book->leftOf($chosen),
            'mayHavePaid' => $chosen === null ? collect() : $this->book->mayHavePaid($chosen),
            'mayBe' => $chosen === null ? collect() : $transfers->mayBe($chosen),
            'statements' => $chosen === null ? collect() : ChannelStatement::query()->inForce()->where('currency', $chosen->currency)->whereHas('source', static fn ($source) => $source
                ->where('legal_entity_id', $account->legal_entity_id)->where('storefront_country', $account->storefront_country))->with('source')->latest('period_until')->limit(self::A_PAGE)->get(),
        ]);
    }

    public function take(BankFileRequest $request, string $account): RedirectResponse
    {
        $account = ChannelBankAccount::query()->findOrFail($account);
        try {
            $file = $this->book->take(account: $account, file: $request->file('sheet')->getRealPath(), name: $request->file('sheet')->getClientOriginalName(), told: $request->validated(), by: auth('admin')->id());
        } catch (NotTaken $refusal) {
            return back()->withInput()->withErrors(['sheet' => $refusal->getMessage()]);
        }
        ToastMagic::success(translate('new_lines') . ': ' . number_format($file->lines_taken) . ' ' . translate('lines_that_were_here_already') . ': ' . number_format($file->lines_known));

        return redirect()->route('admin.accounting.odoo.settlements.bank.account', $account->id);
    }

    public function payout(Request $request, string $line, TransfersOfCarriers $transfers): RedirectResponse
    {
        $line = $this->lineOf($line);
        $money = ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:99999999999'];
        $told = $request->validate([
            'payout' => ['required', 'regex:/^(transfer-)?\d{1,18}$/'],
            'amount' => $money,
            'settled' => $money,
            'bank_fee' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999999'],
            'rate' => ['nullable', 'numeric', 'decimal:0,10', 'gt:0', 'max:1000000'],
            'exchanged_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        if (str_starts_with((string) $told['payout'], self::OF_A_CARRIER)) {
            return $this->does(fn () => $transfers->arrived(
                line: $line,
                transfer: (int) substr($told['payout'], strlen(self::OF_A_CARRIER)),
                amount: isset($told['amount']) ? (string) $told['amount'] : null,
                bankFee: isset($told['bank_fee']) ? (string) $told['bank_fee'] : null,
                by: auth('admin')->id(),
            ));
        }
        $payout = ChannelPayout::query()->inForce()->findOrFail($told['payout']);

        return $this->does(fn () => $this->book->payout(line: $line, payout: $payout, told: array_map(static fn (mixed $value): ?string => $value === null ? null : (string) $value, array_diff_key($told, ['payout' => null, 'exchanged_on' => null]) + ['rate_day' => $told['exchanged_on'] ?? null]), by: auth('admin')->id()));
    }

    public function fee(Request $request, string $line): RedirectResponse
    {
        $line = $this->lineOf($line);
        $told = $request->validate([
            'statement' => ['required', 'integer'],
            'kind' => ['required', Rule::in(array_column(MovementKind::fees(), 'value'))],
            'amount' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:99999999999'],
        ]);
        $statement = ChannelStatement::query()->inForce()->with('source')->findOrFail($told['statement']);

        return $this->does(fn () => $this->book->fee(line: $line, statement: $statement, kind: MovementKind::from($told['kind']), amount: isset($told['amount']) ? (string) $told['amount'] : null, by: auth('admin')->id()));
    }

    public function reverse(Request $request, string $line): RedirectResponse
    {
        $line = $this->lineOf($line);
        $by = $line->account->lines()->inForce()->findOrFail($request->validate(['by' => ['required', 'integer']])['by']);

        return $this->does(fn () => $this->book->reverse(line: $line, by: $by));
    }

    public function decideRepeat(Request $request, string $line): RedirectResponse
    {
        $line = $this->lineOf($line);
        $isTheSame = (bool) $request->validate(['is_the_same' => ['required', 'boolean']])['is_the_same'];

        return $this->does(fn () => $this->book->decideRepeat(line: $line, isTheSame: $isTheSame), $line->bank_account_id);
    }

    public function takeBack(string $use): RedirectResponse
    {
        $this->isOpen();
        $use = ChannelBankUse::query()->standing()->whereHas('bankLine')->findOrFail($use);

        return $this->does(fn () => $this->book->takeBack($use));
    }

    private function isOpen(): void
    {
        abort_unless($this->switches->readsTheBank(), 404);
    }

    private function lineOf(string $id): ChannelBankLine
    {
        $this->isOpen();

        return ChannelBankLine::query()->inForce()->with('account')->findOrFail($id);
    }

    private function does(callable $what, ?int $thenTo = null): RedirectResponse
    {
        try {
            $what();
            ToastMagic::success(translate('it_is_written_down'));
        } catch (NotTaken $refusal) {
            ToastMagic::warning($refusal->getMessage());
        }

        return $thenTo === null ? back() : redirect()->route('admin.accounting.odoo.settlements.bank.account', $thenTo);
    }
}
