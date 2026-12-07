<?php

namespace Tests\Support\Concurrency;

use App\Http\Controllers\Admin\Deliveryman\DeliverymanWithdrawController;
use App\Http\Controllers\RestAPI\v2\delivery_man\WithdrawController as CourierWithdrawController;
use App\Http\Controllers\Vendor\DeliveryMan\DeliveryManWithdrawController as VendorDeliveryManWithdrawController;
use App\Http\Requests\Vendor\DeliveryManWithdrawRequest;
use App\Models\DeliveryMan;
use App\Models\Seller;
use App\Services\DeliveryManService;
use App\Services\DeliveryManWalletService;
use App\Services\DeliveryManWithdrawService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * What a worker process does in the races over a delivery man's money: the DECISION of a withdrawal
 * (tests/Feature/Concurrency/DeliveryManWithdrawConcurrencyTest.php) and the FILING of one
 * (tests/Feature/Concurrency/CourierWithdrawFilingConcurrencyTest.php), and a COLLECTION of the cash they are holding
 * (tests/Feature/Concurrency/CourierCashCollectionConcurrencyTest.php).
 *
 * Each decision worker calls one of the two screens that decide a delivery man's withdrawal, and pauses after its first read of the request --
 * the read the handler makes before any transaction. Every worker has then seen the same pending request and the same wallet before any
 * of them writes, which is the stale read the row lock inside the settlement has to survive.
 *
 * The actions are called directly: the admin guard and the module permission in front of them are not what races.
 */
final class DeliveryManWithdrawOperations
{
    /**
     * @param array{request_id: int, approved: int, note?: string, hold_microseconds?: int} $args
     * @return array{status: int, body: mixed}
     */
    public static function decideAsAdmin(array $args): array
    {
        self::pauseAfterTheFirstReadOfTheRequest((int) ($args['hold_microseconds'] ?? 0));

        $response = app(DeliverymanWithdrawController::class)->updateStatus(
            request: self::decision($args),
            withdrawId: $args['request_id'],
            deliveryManWithdrawService: app(DeliveryManWithdrawService::class),
            deliveryManWalletService: app(DeliveryManWalletService::class),
        );

        return ['status' => $response->getStatusCode(), 'body' => $response->getData(true)];
    }

    /**
     * @param array{request_id: int, seller_id: int, approved: int, note?: string, hold_microseconds?: int} $args
     * @return array{status: int, body: mixed}
     */
    public static function decideAsVendor(array $args): array
    {
        self::pauseAfterTheFirstReadOfTheRequest((int) ($args['hold_microseconds'] ?? 0));
        auth('seller')->setUser((new Seller())->forceFill(['id' => $args['seller_id'], 'f_name' => 'Shop']));

        $response = (new VendorDeliveryManWithdrawController(
            app(\App\Contracts\Repositories\WithdrawRequestRepositoryInterface::class),
            app(DeliveryManWithdrawService::class),
            app(DeliveryManService::class),
        ))->updateStatus(self::decision($args), $args['request_id']);

        return ['status' => $response->getStatusCode(), 'body' => $response->getData(true)];
    }

    /**
     * One delivery man filing a withdrawal through their own app, holding the wallet's row lock once it has it.
     *
     * The hold is INSIDE the transaction, after the locking read, which is the opposite of the decision operations above: there is no
     * stale read to arrange any more -- the controller reads nothing before the service's transaction -- so what has to be shown is that
     * the second worker WAITS for the row and then sees what the first reserved.
     *
     * @param array{delivery_man_id: int, amount: float|int|string, note?: string, hold_microseconds?: int} $args
     * @return array{status: int, body: mixed}
     */
    public static function file(array $args): array
    {
        self::pauseWhileHoldingTheWalletLock((int) ($args['hold_microseconds'] ?? 0));

        $request = Request::create('/', 'POST', ['amount' => $args['amount'], 'note' => $args['note'] ?? 'please pay me']);
        $request['delivery_man'] = DeliveryMan::query()->find($args['delivery_man_id']);

        $response = app(CourierWithdrawController::class)->sendWithdrawRequest($request, app(DeliveryManWithdrawService::class));

        return ['status' => $response->getStatusCode(), 'body' => $response->getData(true)];
    }

    /**
     * One shop collecting cash a delivery man is holding, holding the wallet's row lock once it has it.
     *
     * The same shape as `file()` above: the hold is INSIDE the transaction, after the locking read, so what is shown is that the second
     * worker WAITS for the row and then sees the cash the first took.
     *
     * @param array{delivery_man_id: int, seller_id: int, amount: float|int|string, hold_microseconds?: int} $args
     * @return array{collection: string}
     */
    public static function collectCash(array $args): array
    {
        self::pauseWhileHoldingTheWalletLock((int) ($args['hold_microseconds'] ?? 0));

        $collection = app(DeliveryManWalletService::class)->collect(
            deliveryManId: $args['delivery_man_id'],
            collectedBy: 'seller',
            collectorId: $args['seller_id'],
            forSellerId: $args['seller_id'],
            amountInBaseMoney: $args['amount'],
        );

        return ['collection' => $collection->value];
    }

    /**
     * Holds the worker after its first read of the wallet inside a transaction -- the read that took the row lock -- so the other worker
     * is certainly waiting on that lock rather than merely following behind.
     */
    private static function pauseWhileHoldingTheWalletLock(int $microseconds): void
    {
        if ($microseconds <= 0) {
            return;
        }

        $held = false;
        DB::listen(static function (QueryExecuted $query) use (&$held, $microseconds): void {
            if ($held || !str_contains($query->sql, 'deliveryman_wallets') || DB::transactionLevel() === 0) {
                return;
            }

            $held = true;
            usleep($microseconds);
        });
    }

    /** @param array{approved: int, note?: string} $args */
    private static function decision(array $args): DeliveryManWithdrawRequest
    {
        return DeliveryManWithdrawRequest::create('/', 'POST', [
            'approved' => $args['approved'],
            'note' => $args['note'] ?? 'decided',
        ]);
    }

    /**
     * Holds the worker after the handler's first read of the withdrawal request, which is made outside any transaction. A read inside one
     * is not paused: the point is to let every worker leave the starting line with the same picture, not to hold a lock open.
     */
    private static function pauseAfterTheFirstReadOfTheRequest(int $microseconds): void
    {
        if ($microseconds <= 0) {
            return;
        }

        $held = false;
        DB::listen(static function (QueryExecuted $query) use (&$held, $microseconds): void {
            if ($held || !str_contains($query->sql, 'withdraw_requests') || DB::transactionLevel() > 0) {
                return;
            }

            $held = true;
            usleep($microseconds);
        });
    }
}
