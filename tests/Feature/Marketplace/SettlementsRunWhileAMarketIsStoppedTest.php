<?php

namespace Tests\Feature\Marketplace;

use App\Models\VendorLedgerEntry;
use App\Models\VendorSettlement;
use App\Services\Marketplace\SettlementEngine;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontLifecycle;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ActivatesStorefront;
use Tests\Support\BuildsWalletAndVendorLedgerSchema;
use Tests\Support\WritesSellerLedger;
use Tests\TestCase;

/**
 * I2-16, the last of the four flows: a settlement run still settles what a seller has already earned while a market is stopped -- DRIVEN.
 *
 * `StorefrontStopContinuityTest` reads the route table, finds no storefront gate on the withdrawal, payout and settlement routes of
 * sellers, vendors, couriers and the staff, and stops there. That catches a gate that was DECLARED. It cannot catch a stop read inside
 * the engine, and it says nothing about whether a settlement actually completes: calculated, approved, paid, with the entries claimed.
 *
 * What is at stake is the seller's side of the same principle the refund test states for the customer. A market is paused for an
 * afternoon -- a supply problem, a licence, a decision of the operations meeting -- and the seller whose goods sold last week is owed
 * money for them. A stop that also stopped paying sellers would turn an operating decision into a default on people who have already
 * delivered, and it would do it silently, because nothing in a route table would show it.
 *
 * Driven on the real `SettlementEngine` through `WritesSellerLedger`, the helper the other settlement tests use, so this runs the code
 * they pin.
 *
 * **A seller's ledger entry carries no market, and that is why the question is asked of the platform and not of the entry.**
 * `vendor_ledger_entries` has a seller, an amount, a currency, a reference and a legal entity, and no country column -- the first draft
 * of this test tried to stamp the earning with the stopped market and failed on `no such column: country` (the `country` on this
 * helper's schema is the customer's, on `users`). So an earning cannot be tied to a storefront here, by this test or by anything else,
 * and "a settlement of the stopped market's earnings" is not a thing the schema can express today. Worth knowing before anyone writes a
 * criterion about settling per market.
 *
 * What CAN be asked, and is, in two shapes, because the weaker one alone could be read as a coincidence of configuration:
 *   - ONE market is stopped and the others keep selling: the ordinary operating case;
 *   - EVERY market the platform knows is stopped at once, which is the strongest form: there is then no selling storefront anywhere for
 *     the engine to have read in place of a stopped one, so a pass cannot be explained by the engine happening to look elsewhere.
 *
 * Each runs in the three stop modes and, as the control, with no stop at all.
 *
 * Teeth, measured by writing a storefront check into `SettlementEngine::calculate()` and taking it out again: the three stopped cases of
 * each test go red -- 6 of the 8 -- and both controls stay green.
 *
 * NOT covered here, and it is the seller-facing half rather than the engine: what a seller's own withdrawal screen shows while their
 * market is stopped. The routes are pinned as ungated by `StorefrontStopContinuityTest`; nothing drives them.
 */
class SettlementsRunWhileAMarketIsStoppedTest extends TestCase
{
    use ActivatesStorefront;
    use BuildsWalletAndVendorLedgerSchema;
    use WritesSellerLedger;

    /** The market the earning belongs to, and the one stopped in every case below. */
    private const STOPPED = 'AE';

    /** Kept selling beside it in the first test, so a refusal could not be read as the platform being down. */
    private const SELLING = 'KW';

    private const EVERY_MARKET = ['AE', 'KW', 'QA', 'BH', 'OM'];

    private const PERSON = 'The head of the Emirates market';

    private const REASON = 'Decision of the operations meeting';

    private SettlementEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildVendorSettlementTables();
        $this->everyMarketSells();
        $this->engine = app(SettlementEngine::class);
    }

    /** @return array<string, array{?string}> the three ways a market is stopped, and no stop at all as the control */
    public static function everyStopAndItsControl(): array
    {
        return [
            'browse only' => [StorefrontLifecycle::BROWSE_ONLY],
            'maintenance' => [StorefrontLifecycle::MAINTENANCE],
            'a redirect' => [StorefrontLifecycle::REDIRECT],
            'no stop (the control)' => [null],
        ];
    }

    #[DataProvider('everyStopAndItsControl')]
    public function test_a_seller_earning_is_still_calculated_approved_and_paid_while_a_market_is_stopped(?string $mode): void
    {
        $this->travelTo(Carbon::parse('2026-11-04 02:00:00'));
        $earning = $this->earning(amount: 100.0);
        $this->stop($mode, self::STOPPED);
        if ($mode !== null) {
            $this->assertTrue(app(StorefrontLifecycle::class)->isOpenForSale(self::SELLING), 'the neighbour really is still selling');
        }

        $this->assertTheSellerIsPaid(amount: 100.0, entry: $earning);
    }

    /**
     * Every market stopped at once: the platform is selling nowhere, and the money a seller has already earned is still settled.
     *
     * The strongest form of the question, and the one a configuration cannot answer by accident -- there is no open storefront left for
     * the engine to have read in place of the stopped one.
     */
    #[DataProvider('everyStopAndItsControl')]
    public function test_a_seller_earning_is_settled_while_every_market_the_platform_knows_is_stopped(?string $mode): void
    {
        $this->travelTo(Carbon::parse('2026-11-04 02:00:00'));
        $earning = $this->earning(amount: 250.0);
        foreach (self::EVERY_MARKET as $country) {
            $this->stop($mode, $country);
        }
        if ($mode !== null) {
            foreach (self::EVERY_MARKET as $country) {
                $this->assertFalse(app(StorefrontLifecycle::class)->isOpenForSale($country), "{$country} is still selling, so this is not the case this test is named for");
            }
        }

        $this->assertTheSellerIsPaid(amount: 250.0, entry: $earning);
    }

    /** The whole settlement, to the end: calculated with the earning in it, approved, paid with its reference, and the entry claimed. */
    private function assertTheSellerIsPaid(float $amount, VendorLedgerEntry $entry): void
    {
        $settlement = $this->engine->calculate(sellerId: self::SELLER);

        $this->assertNotNull($settlement, 'the settlement run found nothing to settle');
        $this->assertSame([$amount, 1], [$settlement->net_amount, $settlement->entry_count], 'the earning is in it');
        $this->assertSame([$entry->id], $this->entriesClaimedBy($settlement->id), 'and the entry is claimed by it');

        $this->travelTo(Carbon::parse('2026-11-04 10:00:00'));
        $this->assertTrue($this->engine->approve($settlement, approvedBy: 3), 'the settlement is approved');
        $this->travelTo(Carbon::parse('2026-11-05 11:00:00'));
        $this->assertTrue($this->engine->markPaid($settlement->fresh(), payoutReference: 'BANK-9', paidBy: 4), 'and paid');

        $paid = $settlement->fresh();
        $this->assertSame(
            [VendorSettlement::STATUS_PAID, 3, 4, 'BANK-9', $amount],
            [$paid->status, (int) $paid->approved_by, (int) $paid->paid_by, $paid->payout_reference, $paid->net_amount],
        );
        $this->assertSame([], $this->unclaimedEntries(self::SELLER), 'nothing of the seller is left owing');
    }

    private function stop(?string $mode, string $country): void
    {
        if ($mode === null) {
            $this->assertTrue(app(StorefrontLifecycle::class)->isOpenForSale($country), 'the control sells, so what follows is the answer of a platform that works');

            return;
        }

        app(StorefrontLifecycle::class)->pause(country: $country, mode: $mode, by: self::PERSON, reason: self::REASON);

        $this->assertSame($mode, app(StorefrontLifecycle::class)->stopModeOf($country), "{$country} really is stopped");
    }

    /** Every market configured and active, so which storefront sells is decided by the stop and by nothing else. */
    private function everyMarketSells(): void
    {
        config(['gcc.storefronts.enabled' => true]);

        foreach (self::EVERY_MARKET as $country) {
            config(["gcc.storefronts.countries.{$country}.active" => true]);
        }

        StorefrontCatalog::flush();
        $this->activateStorefrontFor(...self::EVERY_MARKET);
    }
}
