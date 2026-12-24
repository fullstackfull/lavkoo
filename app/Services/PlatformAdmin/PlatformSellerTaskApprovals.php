<?php

namespace App\Services\PlatformAdmin;

use App\Exceptions\PlatformAdminApiException;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The platform's decision about one DELEGATED task of one shop, in one market (GCC-20 level 2, L2-6).
 *
 * **It writes a decision and never a permission.** This is the whole of the slice and the reason it is of this class. The three tasks of
 * {@see TASKS} are already keys of the shop's own permission catalogue; a role that does not list one is untouched by every row this table can hold.
 * What an approved row does is let a permission THE OWNER OF THE SHOP already delegated go on applying; what a withheld row, or no row at all, does
 * is stop it. So the platform's decision becomes NECESSARY and the seller's permission stops being SUFFICIENT -- a requirement added, which is the
 * exact opposite of the thing the owner's instruction for level 2 forbids -- the granting of an additional permission, quoted in his own words in
 * `docs/gcc/DECISIONS.md`. There is no shape of this table that gives a staff member something their own role does not list, and
 * {@see \Tests\Feature\PlatformAdmin\DailyOperationsSellerTaskApprovalsTest} holds that.
 *
 * **The shop owner is never held to it**, because the owner is not a delegate: `SellerPermissionService::staffCan()` speaks only to staff, and
 * `SellerPrincipal::can()` answers an owner before it reads a permission at all. A decision about a shop therefore cannot lock a shop out of itself.
 *
 * The rules it refuses by:
 *
 *  - **ONE market, named through {@see MarketSelector} and never otherwise**, and the shop must SELL in it. "Sells in it" is
 *    {@see PlatformMarketFigures::sellsInMarket()}, which is the market's own vendor list narrowed to one shop -- so a shop that can be decided about
 *    in Kuwait is exactly a shop the Kuwait card lists, and an operator scoped to one market cannot reach another market's shop.
 *  - **The task must be one of the three.** Every other key of the catalogue is refused with {@see NOT_IN_SCOPE} saying why, so a missing task can be
 *    told from a forbidden one. A fourth is a decision and not a convenience.
 *  - **The decision must be `approved` or `withheld`.** There is no third value and no deletion: a reversal is a new row.
 *  - **Append-only.** The newest row of a (market, shop, task) triple is the decision in force, so the audit line carries the row's id and the
 *    decision, never the operator's note -- the call `platform_market_notes` and `platform_market_settings` each settled before it.
 */
final class PlatformSellerTaskApprovals
{
    public const TABLE = 'platform_seller_task_approvals';

    /** The permission is in force, as far as this platform is concerned. The shop's own role still has to list it. */
    public const APPROVED = 'approved';

    /** The platform has decided this task is not to be delegated in this market. Nothing a role lists makes it reachable while the switch is on. */
    public const WITHHELD = 'withheld';

    public const DECISIONS = [self::APPROVED, self::WITHHELD];

    /**
     * THE WHOLE SCOPE of this action: the delegated tasks the platform decides about, and what each one is.
     *
     * A key is in this list only if all three hold, which is the rule `GCC-20-WRITE-LEVELS-CANDIDATE-LIST.md` asks for in writing:
     *
     *  1. it is already a key of the shop's own permission catalogue ({@see \App\Services\Marketplace\SellerPermissionService::catalog()}), so no new
     *     power is invented here;
     *  2. a decision about it can only NARROW what a staff member may do -- an approved row adds nothing a role does not list;
     *  3. it is a WRITE that the shop's owner delegated to somebody else, which is what makes it worth a platform decision at all.
     *
     * Each of the three is a power a staff member holds only because an owner handed it to them, and each is one an operator of a market has a reason
     * to require a decision about. The reads of the catalogue are not here, and {@see NOT_IN_SCOPE} says why.
     */
    public const TASKS = [
        'payouts.request' => 'A member of the shop\'s team asking for the shop\'s money to be paid out.',
        'promotions.manage' => 'A member of the shop\'s team creating or changing the shop\'s discounts and coupons.',
        'staff.manage' => 'A member of the shop\'s team adding, changing or switching off another member of it.',
    ];

    /**
     * What is deliberately NOT in scope, and why, so a missing task can be told from a forbidden one.
     *
     * Every entry is a key of the same catalogue, and every one of them fails one of the three rules above: a read takes nothing away worth a decision
     * and would blind a shop's own team for no gain, and the catalogue's remaining writes are the ordinary running of a shop the platform has no
     * reason to stand between.
     */
    public const NOT_IN_SCOPE = [
        'products.view' => 'a read of the shop\'s own catalogue: withholding it blinds a team and prevents nothing',
        'orders.view' => 'a read of the shop\'s own orders, for the same reason',
        'finance.view' => 'a read of the shop\'s own figures, for the same reason',
        'reviews.view' => 'a read of the shop\'s own reviews, for the same reason',
        'products.manage' => 'the ordinary running of a shop\'s catalogue, which the owner delegates and the platform does not stand between',
        'orders.manage' => 'the ordinary running of a shop\'s orders, for the same reason',
        'unsent_sales.write_off' => 'whether a sale a phone could not send is given up is the shop\'s own to answer for: the server never had the sale',
        'inventory.manage' => 'the ordinary keeping of a shop\'s stock, for the same reason',
        'shop_settings.manage' => 'the shop\'s own page and opening hours, which are the owner\'s to delegate',
    ];

    /** The longest note an operator may attach, which is {@see PlatformAdminBody}'s own limit: a reason is a line, not a document. */
    public const NOTE_LIMIT = PlatformAdminBody::TEXT_LIMIT;

    /** @var bool|null whether the table exists at all, asked once per process */
    private static ?bool $ready = null;

    public function __construct(private readonly PlatformMarketFigures $figures)
    {
    }

    public function isReady(): bool
    {
        return self::$ready ??= Schema::hasTable(self::TABLE);
    }

    /** Forgets what was read about the table, for a test that migrates it mid-run. */
    public static function forgetTheSchema(): void
    {
        self::$ready = null;
    }

    /**
     * One market's decisions, newest first.
     *
     * The whole log and not only what is in force, because a decision that was reversed is the thing a reader most wants to see: a screen that showed
     * only the current row would answer "approved" for a task that has been withheld and approved again, and say nothing about either.
     *
     * @return array{approvals: list<array<string, mixed>>, total: int}
     */
    public function ofMarket(string $market, int $offset, int $limit): array
    {
        $total = DB::table(self::TABLE)->where(StorefrontMarketRows::COLUMN, $market)->count();
        $approvals = DB::table(self::TABLE)
            ->where(StorefrontMarketRows::COLUMN, $market)
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => $this->shaped(row: $row))
            ->all();

        return ['approvals' => $approvals, 'total' => $total];
    }

    /**
     * Records the platform's decision about one task of one shop, and answers what the decision WAS and what it became.
     *
     * @return array{id: int, market: string, seller_id: int, task: string, from: ?string, to: string}
     *
     * @throws PlatformAdminApiException
     */
    public function decide(
        PlatformAdminPrincipal $principal,
        string $market,
        int $sellerId,
        string $task,
        string $decision,
        ?string $note,
    ): array {
        if (!array_key_exists($task, self::TASKS)) {
            throw PlatformAdminApiException::invalidField(
                field: 'task',
                expected: 'one of ' . implode(', ', array_keys(self::TASKS)),
                extra: ['tasks' => array_keys(self::TASKS)],
            );
        }

        if (!in_array($decision, self::DECISIONS, true)) {
            throw PlatformAdminApiException::invalidField(
                field: 'decision',
                expected: 'one of ' . implode(', ', self::DECISIONS),
                extra: ['decisions' => self::DECISIONS],
            );
        }

        if (!$this->figures->sellsInMarket(sellerId: $sellerId, market: $market)) {
            throw PlatformAdminApiException::shopNotInMarket(market: $market);
        }

        $was = $this->decisionInForce(market: $market, sellerId: $sellerId, task: $task);
        $at = now();

        $id = (int) DB::table(self::TABLE)->insertGetId([
            StorefrontMarketRows::COLUMN => $market,
            'seller_id' => $sellerId,
            'task' => $task,
            'decision' => $decision,
            'decided_by' => $principal->adminId(),
            'decided_at' => $at,
            'note' => $note,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        return [
            'id' => $id,
            'market' => $market,
            'seller_id' => $sellerId,
            'task' => $task,
            'from' => $was,
            'to' => $decision,
        ];
    }

    /**
     * The tasks this shop is APPROVED for, whatever market the decision was taken in: the one question the seller permission seam asks.
     *
     * It asks without a market on purpose. `SellerMarketScope` is the class that knows which market a seller request is working in, and it is built
     * FROM `SellerPermissionService`, so the permission service cannot ask it back without a cycle. Partitioning a shop's team by market is that
     * class's job and has a switch of its own; this one exists to make the platform's decision necessary, not to decide where a team works.
     *
     * A task with no decision at all is NOT in the answer, which is what makes the requirement fail closed: with the switch on, silence refuses. The
     * one exception is an installation where the migration has not run -- there is no log to read, so every task answers as approved and the
     * permission service filters nothing, exactly as the switch being off answers. "Inert until its table exists" is the property every switch of this
     * programme has, and a host serving before its migration must not lock a shop's team out of three tasks.
     *
     * @return list<string>
     */
    public function approvedTasksOf(int|string $sellerId): array
    {
        if (!$this->isReady()) {
            return array_keys(self::TASKS);
        }

        $rows = DB::table(self::TABLE)
            ->where('seller_id', $sellerId)
            ->whereIn('task', array_keys(self::TASKS))
            ->orderBy('id')
            ->get(['task', 'decision']);

        $inForce = [];
        foreach ($rows as $row) {
            $inForce[(string) $row->task] = (string) $row->decision;
        }

        return array_values(array_keys(array_filter($inForce, static fn (string $decision): bool => $decision === self::APPROVED)));
    }

    /** The decision in force for one triple, or null where none has ever been taken. The log is append-only, so that is the greatest id of the three. */
    private function decisionInForce(string $market, int $sellerId, string $task): ?string
    {
        $row = DB::table(self::TABLE)
            ->where(StorefrontMarketRows::COLUMN, $market)
            ->where('seller_id', $sellerId)
            ->where('task', $task)
            ->orderByDesc('id')
            ->first(['decision']);

        return $row === null ? null : (string) $row->decision;
    }

    /** @return array<string, mixed> */
    private function shaped(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'market' => (string) $row->{StorefrontMarketRows::COLUMN},
            'seller_id' => (int) $row->seller_id,
            'task' => (string) $row->task,
            'means' => self::TASKS[(string) $row->task] ?? null,
            'decision' => (string) $row->decision,
            'decided_by' => (int) $row->decided_by,
            'decided_at' => PlatformAdminPresenter::timestamp(moment: Carbon::parse($row->decided_at)),
            'note' => $row->note === null ? null : (string) $row->note,
        ];
    }
}
