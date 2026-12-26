<?php

namespace App\Services\PlatformAdmin;

use App\Exceptions\PlatformAdminApiException;
use App\Models\Admin;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The support issues of one market, and the assignment of one of them to a named employee (GCC-20 level 2, L2-1).
 *
 * The first act of the platform admin API that changes anything but the operator's own session, so the rules it refuses by are written here once and
 * not spread over a controller:
 *
 *  - **An issue belongs to a market.** `support_tickets.storefront_country` records it; a row with none is the DEFAULT storefront's, the rule every
 *    market-bearing table of this platform follows, because every issue raised before the column existed was raised in the only storefront there was.
 *    So the default market reads its own and the unmarked ones, and no other market reads an unmarked one -- the narrowing never widens.
 *  - **An operator acts in their own markets.** The market comes from the issue, is checked against the markets the principal may see, and is never
 *    taken from the request: a request names an issue, not a market, so there is nothing for a caller to claim.
 *  - **An employee is assigned work of their own markets.** The assignee's country scope is read from their own rows ({@see StaffCountryScope::resolve}),
 *    and an employee restricted to Kuwait is not given a Riyadh issue even by an operator who may see both. That is the third isolation the owner asked
 *    for -- by market, by company and by the EMPLOYEE's scope -- and it is the one a market check alone would miss.
 *  - **Assigning grants nothing.** Three columns are written -- who, when, by whom -- and no permission, role or scope of the assignee is touched. An
 *    assignment is a record that somebody has taken an issue; it is not a way of giving them access they did not have, which is a level-3 act and is
 *    not authorised.
 *
 * Nothing here reads or writes what the customer wrote. The list answers the subject, the type, the priority, the status and the times, because an
 * operator deciding who takes an issue needs to know what KIND it is and how long it has waited, and does not need to read the message to decide that.
 * What a customer wrote is personal data the owner has not decided a phone may show, and until he does it is not sent.
 */
final class PlatformSupportIssues
{
    public const TABLE = 'support_tickets';

    public const ASSIGNEE = 'assigned_admin_id';

    /** The two states of an issue, as the panel's switch writes them. */
    public const STATUSES = ['open', 'close'];

    /** The columns an answer of this service is built from: the issue's shape and its state, never what the customer wrote. */
    private const LISTED = ['id', 'subject', 'type', 'priority', 'status', 'created_at', 'updated_at', self::ASSIGNEE, 'assigned_at', 'assigned_by'];

    /** @var bool|null whether the table carries the market and the assignee at all, asked once per process */
    private static ?bool $ready = null;

    public function __construct(
        private readonly PlatformMarkets $markets,
        private readonly StaffCountryScope $scopes,
    ) {
    }

    /** Whether the migration that gives an issue a market and an assignee has run. Until it has, this part of the API answers that it is unavailable. */
    public function isReady(): bool
    {
        return self::$ready ??= Schema::hasTable(self::TABLE)
            && Schema::hasColumn(self::TABLE, StorefrontMarketRows::COLUMN)
            && Schema::hasColumn(self::TABLE, self::ASSIGNEE);
    }

    /** Forgets what was read about the table's shape, for a test that migrates it mid-run. */
    public static function forgetTheSchema(): void
    {
        self::$ready = null;
    }

    /**
     * One market's support issues, newest first, one page at a time.
     *
     * @return array{issues: list<array<string, mixed>>, total: int}
     */
    public function ofMarket(string $market, int $offset, int $limit): array
    {
        $total = $this->inMarket(market: $market)->count();
        $issues = $this->inMarket(market: $market)
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($limit)
            ->get(self::LISTED)
            ->map(fn (object $row): array => $this->shaped(row: $row, market: $market))
            ->all();

        return ['issues' => $issues, 'total' => $total];
    }

    /**
     * Assigns one issue to one employee, and answers what changed.
     *
     * The issue's row is held before it is read, so that whoever it is taken from is who has it at that moment: another writer of the row either ended before
     * this one read it or waits for it to end.
     *
     * @return array{id: int, market: string, from: ?int, to: int}
     *
     * @throws PlatformAdminApiException
     */
    public function assign(PlatformAdminPrincipal $principal, int $issueId, int $assigneeId): array
    {
        ['issue' => $issue, 'market' => $market] = $this->seenBy(principal: $principal, issueId: $issueId, forWriting: true);

        $this->refuseAnAssigneeOutsideTheMarket(assigneeId: $assigneeId, market: $market);

        $was = $issue->{self::ASSIGNEE} === null ? null : (int) $issue->{self::ASSIGNEE};

        DB::table(self::TABLE)->where('id', $issueId)->update([
            self::ASSIGNEE => $assigneeId,
            'assigned_at' => now(),
            'assigned_by' => $principal->adminId(),
        ]);

        return ['id' => $issueId, 'market' => $market, 'from' => $was, 'to' => $assigneeId];
    }

    /** The market an issue was raised in, for the caller that has to ask about the employee's role in it first. */
    public function marketOfIssue(PlatformAdminPrincipal $principal, int $issueId): string
    {
        return $this->seenBy(principal: $principal, issueId: $issueId, forWriting: false)['market'];
    }

    /**
     * Closes an issue or opens it again: the two states the panel's own switch has. The customer is written nothing, and the issue's text is not read.
     *
     * @return array{id: int, market: string, from: string, to: string}
     *
     * @throws PlatformAdminApiException
     */
    public function setStatus(PlatformAdminPrincipal $principal, int $issueId, string $status): array
    {
        ['issue' => $issue, 'market' => $market] = $this->seenBy(principal: $principal, issueId: $issueId, forWriting: true);

        DB::table(self::TABLE)->where('id', $issueId)->update(['status' => $status, 'updated_at' => now()]);

        return ['id' => $issueId, 'market' => $market, 'from' => (string) $issue->status, 'to' => $status];
    }

    /**
     * An issue of a market this operator sees; held until the act is written, when it is read for one.
     *
     * @return array{issue: object, market: string}
     *
     * @throws PlatformAdminApiException when there is no such issue, or its market is not one of the operator's
     */
    private function seenBy(PlatformAdminPrincipal $principal, int $issueId, bool $forWriting): array
    {
        $issue = DB::table(self::TABLE)->where('id', $issueId)->when($forWriting, static fn ($query) => $query->lockForUpdate())->first(['id', 'status', StorefrontMarketRows::COLUMN, self::ASSIGNEE]);

        if ($issue === null) {
            throw PlatformAdminApiException::supportIssueNotFound();
        }

        $market = $this->marketOf(recorded: $issue->{StorefrontMarketRows::COLUMN} ?? null);

        if ($market === null || !$principal->canSee(market: $market)) {
            throw PlatformAdminApiException::marketNotAllowed();
        }

        return ['issue' => $issue, 'market' => $market];
    }

    /**
     * Refuses an employee who is not of this market, and one who cannot take work at all.
     *
     * An employee with no scope row is unrestricted and may take any market's issue, which is what `resolve()` answering null means and what the panel
     * already grants them. An employee restricted to markets that do not include this one is refused, whoever is asking: an operator who may see two
     * markets is not thereby able to put one market's work on the other market's employee.
     *
     * @throws PlatformAdminApiException
     */
    private function refuseAnAssigneeOutsideTheMarket(int $assigneeId, string $market): void
    {
        $assignee = Admin::query()->find($assigneeId, ['id', 'admin_role_id', 'status']);

        if ($assignee === null || (int) $assignee->getAttribute('status') !== 1) {
            throw PlatformAdminApiException::assigneeNotAvailable();
        }

        $countries = $this->scopes->resolve(adminId: $assigneeId, roleId: $assignee->getAttribute('admin_role_id') === null ? null : (int) $assignee->getAttribute('admin_role_id'));

        if ($countries !== null && !in_array($market, $countries, true)) {
            throw PlatformAdminApiException::assigneeNotInMarket(market: $market);
        }
    }

    /** The market a recorded value means: its own, or the default storefront's when the row carries none. Null when the value names no configured market. */
    private function marketOf(mixed $recorded): ?string
    {
        $code = is_string($recorded) && trim($recorded) !== '' ? strtoupper(trim($recorded)) : $this->markets->defaultCountry();

        return in_array($code, $this->markets->codes(), true) ? $code : null;
    }

    /**
     * One market's issues: the rows that name it, and -- for the default market alone -- the rows that name none.
     *
     * @return \Illuminate\Database\Query\Builder
     */
    private function inMarket(string $market): \Illuminate\Database\Query\Builder
    {
        $query = DB::table(self::TABLE);

        return $market === $this->markets->defaultCountry()
            ? $query->where(fn ($scoped) => $scoped->where(StorefrontMarketRows::COLUMN, $market)->orWhereNull(StorefrontMarketRows::COLUMN))
            : $query->where(StorefrontMarketRows::COLUMN, $market);
    }

    /** @return array<string, mixed> */
    private function shaped(object $row, string $market): array
    {
        return [
            'id' => (int) $row->id,
            'market' => $market,
            'subject' => $row->subject === null ? null : (string) $row->subject,
            'type' => $row->type === null ? null : (string) $row->type,
            'priority' => $row->priority === null ? null : (string) $row->priority,
            'status' => $row->status === null ? null : (string) $row->status,
            'assigned_to' => $row->{self::ASSIGNEE} === null ? null : (int) $row->{self::ASSIGNEE},
            'assigned_by' => $row->assigned_by === null ? null : (int) $row->assigned_by,
            'assigned_at' => $this->moment(stored: $row->assigned_at),
            'created_at' => $this->moment(stored: $row->created_at),
            'updated_at' => $this->moment(stored: $row->updated_at),
        ];
    }

    /** A moment the query builder read as the engine stored it, as the API states every moment: UTC, ISO 8601, or null. */
    private function moment(mixed $stored): ?string
    {
        return $stored === null ? null : PlatformAdminPresenter::timestamp(moment: Carbon::parse(time: $stored));
    }
}
