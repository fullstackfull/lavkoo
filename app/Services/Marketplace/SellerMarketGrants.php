<?php

namespace App\Services\Marketplace;

use App\Exceptions\SellerMarketGrantRefusedException;
use App\Models\Seller;
use App\Models\SellerRole;
use App\Models\SellerStaff;
use App\Services\AuditLogger;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Giving a shop, or one person of its staff, the markets it works in, and taking them back (K-09, k:206 and k:208). Called by the two console commands an
 * operator runs on the server and by nothing a request can reach: a market is given by the platform and never taken by whoever would use it.
 *
 * A shop, or a person, with no market stored is held to none in particular. So the first market given NARROWS, and taking back the last one WIDENS, which
 * is why that has to be asked for by name.
 */
final class SellerMarketGrants
{
    /** Leaves the role of each market as it is stored; `null` would say "their own role". */
    public const ROLE_AS_IT_IS = 0;

    public function __construct(private readonly SellerMarketScope $scope, private readonly AuditLogger $audit)
    {
    }

    public function tableExists(): bool
    {
        return Schema::hasTable(SellerMarketScope::TABLE);
    }

    /**
     * The markets of a list the operator typed, in any case.
     *
     * @return list<string>
     *
     * @throws SellerMarketGrantRefusedException
     */
    public function parseMarkets(string $given): array
    {
        $markets = array_values(array_unique(array_filter(array_map(static fn (string $code): string => strtoupper(trim($code)), explode(',', $given)))));
        $unknown = array_diff($markets, $this->scope->configuredMarkets());

        if ($markets === [] || $unknown !== []) {
            throw new SellerMarketGrantRefusedException(
                ($markets === [] ? 'Name at least one market.' : implode(', ', $unknown) . ' is not a market of this platform.')
                . ' The markets are ' . implode(', ', $this->scope->configuredMarkets()) . '.'
            );
        }

        sort($markets);

        return $markets;
    }

    /**
     * What is stored for the shop (staff 0) or for one person of it: the role each market names, null for "their own role".
     *
     * @return array<string, int|null>
     */
    public function stored(int $sellerId, int $staffId = SellerMarketScope::OWNER_STAFF_ID): array
    {
        return $this->asMarkets($this->rows(sellerId: $sellerId, staffId: $staffId)->get(['country', 'seller_role_id']));
    }

    /**
     * Gives markets, and with a role changes the one that decides in them. What is asked for is worked out and refused in the same way whether or not it is
     * written, so the report an operator reads first is the report of what will happen.
     *
     * @param list<string> $markets as {@see parseMarkets()} answers them
     * @param int|null $roleId a role of the shop, null for the person's own role, or ROLE_AS_IT_IS
     *
     * @return array{before: array<string, int|null>, after: array<string, int|null>}
     *
     * @throws SellerMarketGrantRefusedException
     */
    public function give(int $sellerId, int $staffId, array $markets, ?int $roleId, ?SellerMarketDecision $decision): array
    {
        $this->refuseAStranger(sellerId: $sellerId, staffId: $staffId);
        $this->refuseARoleOfAnother(sellerId: $sellerId, staffId: $staffId, roleId: $roleId);

        return $this->change(sellerId: $sellerId, staffId: $staffId, action: 'seller_market_scope.granted', decision: $decision, plan: function (array $before) use ($sellerId, $staffId, $markets, $roleId): array {
            $this->refuseAMarketTheShopIsNotGiven(sellerId: $sellerId, staffId: $staffId, markets: $markets);
            $after = $before;

            foreach ($markets as $market) {
                $after[$market] = $roleId === self::ROLE_AS_IT_IS ? $before[$market] ?? null : $roleId;
            }

            return $after;
        });
    }

    /**
     * Takes markets back, and refuses to take the last one unless every market is asked for: with none stored nothing narrows the shop or the person.
     *
     * @param list<string>|null $markets null for all of them
     *
     * @return array{before: array<string, int|null>, after: array<string, int|null>}
     *
     * @throws SellerMarketGrantRefusedException
     */
    public function takeBack(int $sellerId, int $staffId, ?array $markets, ?SellerMarketDecision $decision): array
    {
        return $this->change(sellerId: $sellerId, staffId: $staffId, action: 'seller_market_scope.revoked', decision: $decision, plan: static function (array $before) use ($markets): array {
            $after = $markets === null ? [] : array_diff_key($before, array_flip($markets));

            if ($markets !== null && $after === [] && $before !== []) {
                throw new SellerMarketGrantRefusedException(
                    'Taking back ' . implode(', ', array_keys($before)) . ' would leave no market stored, and with none nothing narrows them. Use --all if that is what you mean.'
                );
            }

            return $after;
        });
    }

    /**
     * Works out a change and, with a decision, writes it: the rows and their audit line together or not at all. The rows of the whole shop are held while it is
     * worked out, so a market taken from the shop and one given to its staff at the same moment wait for each other.
     *
     * @param Closure(array<string, int|null>): array<string, int|null> $plan
     *
     * @return array{before: array<string, int|null>, after: array<string, int|null>}
     */
    private function change(int $sellerId, int $staffId, string $action, ?SellerMarketDecision $decision, Closure $plan): array
    {
        if ($decision === null) {
            $before = $this->stored(sellerId: $sellerId, staffId: $staffId);

            return ['before' => $before, 'after' => $this->sorted($plan($before))];
        }

        $decidedBy = DB::table('admins')->where('id', $decision->adminId)->value('name')
            ?? throw new SellerMarketGrantRefusedException("There is no admin {$decision->adminId} to record as the one who decided.");

        return DB::transaction(function () use ($sellerId, $staffId, $action, $decision, $decidedBy, $plan): array {
            DB::table('sellers')->where('id', $sellerId)->lockForUpdate()->value('id');
            $before = $this->asMarkets($this->rows(sellerId: $sellerId, staffId: $staffId)->lockForUpdate()->get(['country', 'seller_role_id']));
            $after = $this->sorted($plan($before));

            if ($after === $before) {
                return ['before' => $before, 'after' => $after];
            }

            $this->write(sellerId: $sellerId, staffId: $staffId, before: $before, after: $after);

            // A change of who may work where whose line cannot be written is not made: recordOrFail, and inside the transaction.
            $this->audit->recordOrFail(
                action: $action,
                subject: $staffId === SellerMarketScope::OWNER_STAFF_ID ? ['type' => 'seller', 'id' => $sellerId] : ['type' => 'seller_staff', 'id' => $staffId],
                before: ['markets' => $before],
                after: ['markets' => $after],
                context: ['seller_id' => $sellerId, 'by' => 'console', 'decided_by' => $decision->adminId, 'decided_by_name' => $decidedBy, 'reason' => $decision->reason]
                    + ($after === [] ? ['widens' => 'no market is stored afterwards, so nothing narrows them'] : []),
                country: $this->theOneMarketOf($before, $after),
            );

            return ['before' => $before, 'after' => $after];
        });
    }

    /**
     * @param array<string, int|null> $before
     * @param array<string, int|null> $after
     */
    private function write(int $sellerId, int $staffId, array $before, array $after): void
    {
        $this->rows(sellerId: $sellerId, staffId: $staffId)->whereIn('country', array_keys(array_diff_key($before, $after)))->delete();

        foreach ($after as $market => $roleId) {
            if (!array_key_exists($market, $before)) {
                DB::table(SellerMarketScope::TABLE)->insert([
                    'seller_id' => $sellerId, 'staff_id' => $staffId, 'country' => $market, 'seller_role_id' => $roleId, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } elseif ($before[$market] !== $roleId) {
                $this->rows(sellerId: $sellerId, staffId: $staffId)->where('country', $market)->update(['seller_role_id' => $roleId, 'updated_at' => now()]);
            }
        }
    }

    /** The market a line is filed under: the one that changed, and none when several did. */
    private function theOneMarketOf(array $before, array $after): ?string
    {
        $changed = array_filter(
            array_unique([...array_keys($before), ...array_keys($after)]),
            static fn (string $market): bool => array_key_exists($market, $before) !== array_key_exists($market, $after) || $before[$market] !== $after[$market],
        );

        return count($changed) === 1 ? reset($changed) : null;
    }

    /** @throws SellerMarketGrantRefusedException */
    private function refuseAStranger(int $sellerId, int $staffId): void
    {
        if (!Seller::query()->whereKey($sellerId)->exists()) {
            throw new SellerMarketGrantRefusedException("There is no seller {$sellerId}.");
        }

        if ($staffId !== SellerMarketScope::OWNER_STAFF_ID && !SellerStaff::query()->whereKey($staffId)->where('seller_id', $sellerId)->exists()) {
            throw new SellerMarketGrantRefusedException("Seller {$sellerId} has no staff member {$staffId}.");
        }
    }

    /** @throws SellerMarketGrantRefusedException */
    private function refuseARoleOfAnother(int $sellerId, int $staffId, ?int $roleId): void
    {
        if ($roleId === self::ROLE_AS_IT_IS) {
            return;
        }

        if ($staffId === SellerMarketScope::OWNER_STAFF_ID) {
            throw new SellerMarketGrantRefusedException('The owner of a shop is not held to a role. Name the staff member the role is for, with --staff.');
        }

        $role = $roleId === null ? null : SellerRole::query()->whereKey($roleId)->where('seller_id', $sellerId)->first()
            ?? throw new SellerMarketGrantRefusedException("Seller {$sellerId} has no role {$roleId}.");

        if ($role !== null && ($role->status ?? SellerRole::STATUS_ACTIVE) !== SellerRole::STATUS_ACTIVE) {
            throw new SellerMarketGrantRefusedException("Role {$roleId} ({$role->name}) is switched off, so it would allow nothing in a market.");
        }
    }

    /**
     * A person is held under their shop, so a market the shop is not given would be stored and never work.
     *
     * @param list<string> $markets
     *
     * @throws SellerMarketGrantRefusedException
     */
    private function refuseAMarketTheShopIsNotGiven(int $sellerId, int $staffId, array $markets): void
    {
        $ofTheShop = $staffId === SellerMarketScope::OWNER_STAFF_ID ? [] : array_keys($this->stored(sellerId: $sellerId));
        $outside = $ofTheShop === [] ? [] : array_diff($markets, $ofTheShop);

        if ($outside !== []) {
            throw new SellerMarketGrantRefusedException("Seller {$sellerId} is given " . implode(', ', $ofTheShop) . ' and not ' . implode(', ', $outside) . ', so nobody who works there can be. Give it to the shop first.');
        }
    }

    private function rows(int $sellerId, int $staffId): Builder
    {
        return DB::table(SellerMarketScope::TABLE)->where('seller_id', $sellerId)->where('staff_id', $staffId);
    }

    /** @return array<string, int|null> */
    private function asMarkets(Collection $rows): array
    {
        return $this->sorted($rows->mapWithKeys(static fn (object $row): array => [(string) $row->country => $row->seller_role_id === null ? null : (int) $row->seller_role_id])->all());
    }

    /**
     * @param array<string, int|null> $markets
     *
     * @return array<string, int|null>
     */
    private function sorted(array $markets): array
    {
        ksort($markets);

        return $markets;
    }
}
