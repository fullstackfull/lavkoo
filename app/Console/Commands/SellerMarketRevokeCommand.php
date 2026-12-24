<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsASellerMarketRequest;
use App\Exceptions\SellerMarketGrantRefusedException;
use App\Services\Marketplace\SellerMarketGrants;
use App\Services\Marketplace\SellerMarketScope;
use Illuminate\Console\Command;

class SellerMarketRevokeCommand extends Command
{
    use ReadsASellerMarketRequest;

    protected $signature = 'gcc:seller-market:revoke
        {seller_id : The id of the seller}
        {markets? : Comma-separated markets to take back}
        {--all : Take back every market, after which nothing narrows them}
        {--staff= : The id of one staff member of that seller. Left out, the markets are the shop\'s own}
        {--revoked-by= : Needed with --write. The id of the admin who decided this}
        {--reason= : Needed with --write. Why}
        {--write : Make the change. Without it the command says what would change}';

    protected $description = 'Take markets back from a seller or one of its staff. Taking back the last one widens them, so it needs --all. Only an operator on the server can do this';

    public function handle(SellerMarketGrants $grants, SellerMarketScope $scope): int
    {
        if (!$grants->tableExists()) {
            $this->error('The table ' . SellerMarketScope::TABLE . ' does not exist yet. Run the migrations first.');

            return self::FAILURE;
        }

        $given = $this->argument('markets');

        if ($this->option('all') === ($given !== null)) {
            $this->error($given === null ? 'Name the markets to take back, or use --all.' : 'Use either a list of markets or --all, not both.');

            return self::FAILURE;
        }

        try {
            $sellerId = $this->positive(given: $this->argument('seller_id'), what: 'The seller id');
            $staffId = $this->staffId();
            $outcome = $grants->takeBack(
                sellerId: $sellerId,
                staffId: $staffId,
                markets: $given === null ? null : $grants->parseMarkets(given: (string) $given),
                decision: $this->decision(by: 'revoked-by'),
            );
        } catch (SellerMarketGrantRefusedException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $this->report(outcome: $outcome, sellerId: $sellerId, staffId: $staffId, grants: $grants, scope: $scope);

        return self::SUCCESS;
    }
}
