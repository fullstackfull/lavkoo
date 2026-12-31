<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Admin\OperationalCosts\CsvDownload;
use App\Models\Currency;
use App\Models\Profile\ProfileLedgerEntry;
use App\Models\Profile\ProfileStatement;
use App\Models\Profile\PublicProfile;
use App\Services\AuditLogger;
use App\Services\Profiles\Commission\CommissionFigures;
use App\Services\Profiles\Commission\CommissionSheet;
use App\Services\Profiles\Commission\CommissionStatements;
use App\Services\Profiles\Commission\CommissionWords;
use App\Services\Profiles\Commission\SecondPerson;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What each person is to be paid. Nothing here pays: a statement only says that somebody paid outside the shop. */
class CommissionStatementController extends CommissionPages
{
    private const ON_A_PAGE = 20;

    public function __construct(private readonly CommissionStatements $statements, private readonly SecondPerson $second)
    {
    }

    public function index(CommissionFigures $figures): View
    {
        $each = $figures->each();
        $statements = ProfileStatement::query()->latest('id')->paginate(self::ON_A_PAGE);

        return view('admin-views.creator-commissions.statements', [
            'isTrial' => $figures->speaksOfATrial(),
            'each' => $each->map(fn (array $row): array => $row + ['payable' => $this->statements->payable($figures->speaksOfATrial() ? $row['ready'] : $row['approved'], $row['currency'])]),
            'statements' => $statements,
            'open' => ProfileStatement::query()->whereNotNull('open_key')->pluck('id', 'open_key')->all(),
            'people' => CommissionWords::people($each->pluck('profile_id')->merge($statements->pluck('profile_id'))),
            'everybody' => CommissionWords::people(PublicProfile::query()->pluck('id')),
            'currencies' => Currency::query()->where('status', 1)->orderBy('code')->pluck('code')->all(),
            'asked' => $this->second->waiting(CommissionStatements::WORKFLOW_ENTRY),
            'me' => $this->me(),
        ]);
    }

    public function show(ProfileStatement $statement): View
    {
        return view('admin-views.creator-commissions.statement', [
            'statement' => $statement,
            'person' => CommissionWords::people([$statement->profile_id])[$statement->profile_id] ?? '',
            'entries' => $statement->entries()->paginate(self::ON_A_PAGE * 2),
            'orders' => CommissionSheet::ordersOf($statement),
            'saysTooMuch' => $this->statements->saysTooMuch($statement),
            'asked' => ($this->second->waiting(CommissionStatements::WORKFLOW)->get($statement->id) ?? $this->second->waiting(CommissionStatements::WORKFLOW_PAID)->get($statement->id)),
            'me' => $this->me(),
            'somebodyElse' => $this->second->isThere(auth('admin')->user()),
        ]);
    }

    public function draw(Request $request): RedirectResponse
    {
        $sent = $request->validate(['profile_id' => ['required', 'integer'], 'currency' => ['required', 'string', 'max:8'], 'company' => ['required', 'integer', 'min:0']]);

        return $this->done(
            fn () => $this->statements->draw(PublicProfile::query()->findOrFail($sent['profile_id']), $sent['currency'], (int) $sent['company'], $this->me()),
            translate('the_statement_waits_for_a_second_person'),
        );
    }

    public function cancel(ProfileStatement $statement): RedirectResponse
    {
        return $this->done(fn () => $this->statements->cancel($statement), translate('the_statement_is_cancelled_and_its_lines_wait_for_the_next_one'));
    }

    public function paid(Request $request, ProfileStatement $statement): RedirectResponse
    {
        $sent = $request->validate(['paid_on' => ['required', 'date', 'before_or_equal:today'], 'paid_note' => ['required', 'string', 'max:200']]);

        return $this->done(fn () => $this->statements->writeThatItWasPaid($statement, Carbon::parse($sent['paid_on']), $sent['paid_note'], $this->me()), translate('it_counts_as_paid_when_a_second_person_agrees'));
    }

    public function enter(Request $request): RedirectResponse
    {
        $sent = $request->validate([
            'profile_id' => ['required', 'integer', Rule::exists('public_profiles', 'id')], 'type' => ['required', Rule::in(ProfileLedgerEntry::BY_HAND)], 'amount' => ['required', 'numeric', 'not_in:0', 'between:-999999999,999999999'],
            'currency' => ['required', 'string', Rule::exists('currencies', 'code')], 'note' => ['required', 'string', 'max:200'],
        ]);

        return $this->done(
            fn () => $this->statements->enter(PublicProfile::query()->findOrFail($sent['profile_id']), $sent['type'], (float) $sent['amount'], $sent['currency'], $sent['note'], $this->me()),
            translate('the_amount_waits_for_a_second_person'),
        );
    }

    public function export(ProfileStatement $statement, CsvDownload $download, CommissionSheet $sheet, AuditLogger $audit): StreamedResponse
    {
        $audit->record(action: 'creator_statement.exported', subject: $statement);

        return $download->stream("$statement->reference.csv", $sheet->headingsOfAStatement(), $sheet->rowsOfAStatement($statement));
    }
}
