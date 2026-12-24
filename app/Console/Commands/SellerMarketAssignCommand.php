<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsASellerMarketRequest;
use App\Exceptions\SellerMarketGrantRefusedException;
use App\Services\Marketplace\SellerMarketGrants;
use App\Services\Marketplace\SellerMarketScope;
use Illuminate\Console\Command;

class SellerMarketAssignCommand extends Command
{
    use ReadsASellerMarketRequest;

    protected $signature = 'gcc:seller-market:assign
        {seller_id : The id of the seller}
        {markets : Comma-separated markets, such as SA,KW}
        {--staff= : The id of one staff member of that seller. Left out, the markets are the shop\'s own and bound everybody in it}
        {--role= : The id of the role that decides what the staff member may do in these markets, instead of their own}
        {--own-role : The staff member\'s own role decides in these markets again}
        {--granted-by= : Needed with --write. The id of the admin who decided this}
        {--reason= : Needed with --write. Why}
        {--write : Make the change. Without it the command says what would change}';

    protected $description = 'Give a seller, or one of its staff, the markets they work in. The first market given narrows them to it. Only an operator on the server can do this; no request can';

    public function handle(SellerMarketGrants $grants, SellerMarketScope $scope): int
    {
        if (!$grants->tableExists()) {
            $this->error('The table ' . SellerMarketScope::TABLE . ' does not exist yet. Run the migrations first.');

            return self::FAILURE;
        }

        try {
            $sellerId = $this->positive(given: $this->argument('seller_id'), what: 'The seller id');
            $staffId = $this->staffId();
            $outcome = $grants->give(
                sellerId: $sellerId,
                staffId: $staffId,
                markets: $grants->parseMarkets(given: (string) $this->argument('markets')),
                roleId: $this->roleAskedFor(),
                decision: $this->decision(by: 'granted-by'),
            );
        } catch (SellerMarketGrantRefusedException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $this->report(outcome: $outcome, sellerId: $sellerId, staffId: $staffId, grants: $grants, scope: $scope);

        return self::SUCCESS;
    }

    /** @throws SellerMarketGrantRefusedException */
    private function roleAskedFor(): ?int
    {
        if ($this->option('own-role')) {
            return $this->option('role') === null ? null : throw new SellerMarketGrantRefusedException('Use either --role or --own-role, not both.');
        }

        return $this->option('role') === null ? SellerMarketGrants::ROLE_AS_IT_IS : $this->positive(given: $this->option('role'), what: '--role');
    }
}
