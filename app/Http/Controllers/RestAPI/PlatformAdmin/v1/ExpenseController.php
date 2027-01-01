<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\ExpenseRefusedException;
use App\Exceptions\PlatformAdminApiException;
use App\Http\Requests\Admin\Odoo\ExpenseRequest;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\Odoo\Expenses\ExpenseApprovals;
use App\Services\Odoo\Expenses\ExpenseFilters;
use App\Services\Odoo\Expenses\ExpensePapers;
use App\Services\Odoo\Expenses\ExpensePayments;
use App\Services\Odoo\Expenses\ExpenseSettings;
use App\Services\Odoo\Expenses\ExpensesOnThePhone;
use App\Services\PlatformAdmin\Management\PlatformFormCheck;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformPagination;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The running costs of one company from the management app: read, photographed, decided on, and their payments written down. The pages and the app ask the same services. */
class ExpenseController extends ManagementController
{
    public function __construct(
        MarketSelector $selector,
        private readonly PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly ExpensesOnThePhone $expenses,
        private readonly ExpenseSettings $settings,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    /** Nothing of it is there while the switch of the phone is off, whoever asks. */
    public function callAction($method, $parameters)
    {
        abort_unless($this->settings->isOn(switch: ExpenseSettings::PHONE), 404);

        return parent::callAction($method, $parameters);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'What running one company cost this month, what waits, and what the form offers',
        description: 'For ONE market (`market`, required). `month` is null for an employee who sees only their own expenses. `may` says what this employee may do here, by the roles the shop named. No amount is added to one of another company.',
        idempotent: true,
    )]
    public function desk(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);

        return $this->answer(request: $request, market: $market, module: PlatformPanelHand::COSTS, read: fn (): array => $this->expenses->desk(admin: $this->employee(request: $request), country: $market));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The expenses of one company, newest first',
        description: 'For ONE market (`market`, required). `view` is one of all, waiting, due, overdue, paid, recurring, without_paper, alike, unmatched, refused; `q`, `category`, `nature`, `from` and `to` narrow it. An employee who may not see all of them is given their own.',
        idempotent: true,
    )]
    public function index(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);

        return $this->page(request: $request, market: $market, module: PlatformPanelHand::COSTS, rows: 'expenses', read: fn (PlatformPagination $page): array => $this->expenses->rows(
            admin: $this->employee(request: $request),
            country: $market,
            filters: ExpenseFilters::fromRequest(request: $request),
            offset: $page->offset(),
            limit: $page->perPage,
        ));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'One expense, its division, its papers, its payments and its history',
        description: 'For ONE market (`market`, required). `seal` stands for what an approval is given to and is sent back with it. The share of a company this employee does not work for is named without its amount.',
        idempotent: true,
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);

        return $this->answer(request: $request, market: $market, module: PlatformPanelHand::COSTS, read: fn (): array => $this->refusing(fn (): array => $this->expenses->one(admin: $this->employee(request: $request), country: $market, id: $id)));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The file of one paper',
        description: 'For ONE market (`market`, required). The picture or the PDF as it was kept, for whoever may see the expense. It is not to be stored by what carries it.',
        idempotent: true,
    )]
    public function paper(Request $request, int $id, int $paper, ExpensePapers $papers): StreamedResponse
    {
        $market = $this->market(request: $request);

        return $this->hand->carry(request: $request, market: $market, module: PlatformPanelHand::COSTS, work: fn (): StreamedResponse => $this->refusing(function () use ($request, $market, $id, $paper, $papers): StreamedResponse {
            $kept = $this->expenses->find(admin: $this->employee(request: $request), country: $market, id: $id)->papers()->find($paper);

            return $kept === null ? throw PlatformAdminApiException::expenseNotFound() : $papers->read(paper: $kept);
        }));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Write an expense down, with the pictures of its papers',
        description: 'For ONE market (`market`, required), which is the company. The body holds the fields of the form of the panel, `papers[]` and `request_key`, a UUID the app makes once for each form: sent again it answers with the expense that stands. With `submit` it is handed in for approval; when that is refused the draft stays and `held_because` says why.',
        idempotent: true,
    )]
    public function store(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::COSTS, act: function () use ($request, $market): PlatformAdminAct {
            $request->merge(['country' => $market]);
            $typed = PlatformFormCheck::of(request: $request, rules: ExpenseRequest::ofAnExpense(countries: [$market]) + ExpenseRequest::ofPapers() + ['request_key' => ['required', 'uuid'], 'submit' => ['nullable', 'boolean']]);
            $admin = $this->employee(request: $request);
            $written = $this->refusing(fn (): array => $this->expenses->write(
                admin: $admin,
                country: $market,
                typed: array_diff_key($typed, array_flip(['papers', 'paper_kind', 'request_key', 'submit'])),
                papers: array_values($typed['papers'] ?? []),
                paperKind: $typed['paper_kind'] ?? 'bill',
                requestKey: $typed['request_key'],
                isHandedIn: $request->boolean('submit'),
            ));
            $expense = $written['expense'];

            return new PlatformAdminAct(
                market: $market,
                answer: $this->expenses->one(admin: $admin, country: $market, id: $expense->id) + ['is_new' => $written['is_new'], 'held_because' => $written['held_because']],
                before: ['state' => $written['is_new'] ? null : $expense->state->value],
                after: ['state' => $expense->state->value],
                detail: ['expense_id' => $expense->id],
            );
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Add pictures or PDFs to an expense',
        description: 'For ONE market (`market`, required). `papers[]`, with `paper_kind` one of bill, receipt, transfer, other. The same file twice is kept once.',
        idempotent: true,
    )]
    public function addPapers(Request $request, int $id, ExpensePapers $papers): JsonResponse
    {
        return $this->actOn(request: $request, id: $id, rules: ['papers' => ['required', 'array', 'max:10']] + ExpenseRequest::ofPapers(), work: static function (ShopExpense $expense, Admin $admin, array $asked) use ($papers): void {
            foreach ($asked['papers'] as $file) {
                $papers->keep(expense: $expense, file: $file, kind: $asked['paper_kind'] ?? 'other', admin: $admin);
            }
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Hand a draft in for approval',
        description: 'For ONE market (`market`, required). It is refused while it may be a second expense of the same paper, which is decided in the panel.',
        idempotent: false,
    )]
    public function submit(Request $request, int $id, ExpenseApprovals $approvals): JsonResponse
    {
        return $this->actOn(request: $request, id: $id, rules: [], work: static fn (ShopExpense $expense, Admin $admin): ShopExpense => $approvals->submit(expense: $expense, admin: $admin));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Approve an expense, send it back, or refuse it',
        description: 'For ONE market (`market`, required). The body is `decision` (approve, send_back, refuse), `seal` as it was read, and `reason` for the last two. Nobody decides on what they wrote, changed, handed in or are repaid by. An expense whose amount, payee, company or division changed since it was read is not approved.',
        idempotent: false,
    )]
    public function decide(Request $request, int $id, ExpenseApprovals $approvals): JsonResponse
    {
        $rules = ['decision' => ['required', 'in:approve,send_back,refuse'], 'seal' => ['required_if:decision,approve', 'string', 'size:64'], 'reason' => ['required_unless:decision,approve', 'nullable', 'string', 'max:500']];

        return $this->actOn(request: $request, id: $id, rules: $rules, work: static fn (ShopExpense $expense, Admin $admin, array $asked): ShopExpense => match ($asked['decision']) {
            'approve' => $approvals->approve(expense: $expense, admin: $admin, seal: $asked['seal']),
            'send_back' => $approvals->sendBack(expense: $expense, admin: $admin, reason: $asked['reason']),
            'refuse' => $approvals->refuse(expense: $expense, admin: $admin, reason: $asked['reason']),
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Write down a payment that was made',
        description: 'For ONE market (`market`, required). The body is `amount`, `paid_on` and `reference`, the number of the transfer, which counts once however often it is sent. No money moves from here.',
        idempotent: true,
    )]
    public function pay(Request $request, int $id, ExpensePayments $payments): JsonResponse
    {
        $rules = ['amount' => ['required', 'string', 'max:24', 'regex:/^\d+(\.\d+)?$/'], 'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'reference' => ['required', 'string', 'max:120']];

        return $this->actOn(request: $request, id: $id, rules: $rules, work: static fn (ShopExpense $expense, Admin $admin, array $asked): mixed => $payments->record(expense: $expense, typed: $asked, admin: $admin));
    }

    /**
     * @param array<string, mixed> $rules
     * @param Closure(ShopExpense, Admin, array<string, mixed>): mixed $work
     */
    private function actOn(Request $request, int $id, array $rules, Closure $work): JsonResponse
    {
        $market = $this->market(request: $request);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::COSTS, act: function () use ($request, $id, $rules, $work, $market): PlatformAdminAct {
            $asked = PlatformFormCheck::of(request: $request, rules: $rules);
            $admin = $this->employee(request: $request);

            return $this->refusing(function () use ($admin, $market, $id, $work, $asked): PlatformAdminAct {
                $expense = $this->expenses->find(admin: $admin, country: $market, id: $id);
                $before = self::standingOf(expense: $expense->loadCount('papers'));
                $work($expense, $admin, $asked);
                $after = self::standingOf(expense: $expense->refresh()->loadCount('papers'));

                return new PlatformAdminAct(market: $market, answer: $this->expenses->one(admin: $admin, country: $market, id: $id), before: $before, after: $after, detail: ['expense_id' => $id]);
            });
        });
    }

    /** @return array<string, int|string> */
    private static function standingOf(ShopExpense $expense): array
    {
        return ['state' => $expense->state->value, 'payment_state' => $expense->payment_state->value, 'papers' => (int) $expense->papers_count];
    }

    /** The whole row: the abilities of the expenses are asked of the role. */
    private function employee(Request $request): Admin
    {
        return Admin::query()->findOrFail($this->principal(request: $request)->adminId());
    }

    /**
     * @template TAnswer
     *
     * @param Closure(): TAnswer $work
     *
     * @return TAnswer
     */
    private function refusing(Closure $work): mixed
    {
        try {
            return $work();
        } catch (ExpenseRefusedException $refused) {
            throw $refused->reason === ExpensesOnThePhone::NOT_THERE ? PlatformAdminApiException::expenseNotFound() : PlatformAdminApiException::notPossible(reason: $refused->said(), extra: ['rule' => $refused->reason]);
        }
    }
}
