<?php

namespace Tests\Feature\Referral;

use App\Services\Referral\WhatAReferralRewardPays;
use App\Utils\OrderManager;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\TestCase;

/**
 * The same referral reward, paid by five writers, on a store whose default currency is not the dollar (E-16, finding R-039).
 *
 * `ref_earning_exchange_rate` is stored in USD and the wallet ledger is stored in USD, and every wallet writer divides what it is
 * handed by the default currency's rate (`Convert::usd`). Only `OrderManager::generateReferBonusForFirstOrder` multiplies by that
 * rate first, so only it leaves the setting itself in the ledger. The other four hand the writer the stored figure, and three of
 * them reach the ledger -- on this fixture's SAR store, 2.67 against 10.00 for the same order, the same referrer and the same
 * setting. The fourth is the courier's app, whose inline credit the shared writer beats to the grant row in the same request, so
 * the courier already pays 10.00 and the reading moves nothing there; that is measured below and not left to be inferred.
 *
 * Which of the two is right is a question about the unit a wallet credit is stored in, which is E-16's and the owner's
 * (docs/gcc/OPEN-FINANCIAL-DECISIONS.md section 11), so both readings live in
 * {@see \App\Services\Referral\WhatAReferralRewardPays} and the default is the split exactly as it runs. These cases measure both:
 * the default to the halalah, so that adopting the reading is visible as a change rather than as a fix nobody noticed, and the
 * adopted reading, so that the owner's answer is one setting rather than four edits.
 *
 * The figures are read back from the LEDGER ROW and the user row, not from the amount a site hands the writer, because the
 * disagreement is only visible after the writer's own conversion. On a single-currency store the rate is 1 and the two readings
 * agree, which is asserted rather than assumed and is why no shipped installation moves.
 */
class EveryReferralWriterPaysOneFigureTest extends TestCase
{
    use BuildsReferralRewardWorld;

    /** What the shared writer leaves in the ledger, on any store: the setting itself. */
    private const THE_SETTING_ITSELF = 10.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReferralRewardWorld();
        $this->migrateReferralRewardGrants();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * The three sites whose own figure reaches the ledger, by the helper that drives each.
     *
     * The delivery-man app hands the writer the stored figure too, and its call is NEVER the one that pays: the shared writer runs
     * first in that request and takes the grant row, so the inline call credits nothing and the courier's delivery already leaves the
     * shared writer's figure. Measured, and kept as a case of its own below rather than left to a reader to infer from its absence.
     *
     * @return array<string, array{0: string}>
     */
    public static function theThreeSitesThatDivideTheSettingAgain(): array
    {
        return [
            'the vendor panel' => ['deliverThroughVendorPanel'],
            "seller API v3's order-detail status" => ['deliverThroughSellerApiV3OrderDetailStatus'],
            "seller API v3's order-detail update" => ['deliverThroughSellerApiV3UpdateOrderDetails'],
        ];
    }

    public function test_as_it_ships_one_figure_for_every_writer_is_the_reading_in_force(): void
    {
        $this->assertSame(
            WhatAReferralRewardPays::ONE_FIGURE_FOR_EVERY_WRITER,
            WhatAReferralRewardPays::reading(),
            'the owner settled section 11 on 2026-12-21 and one figure for every writer is the shipped default; if this is back to the '
                . 'split, either the decision was reversed on purpose -- docs/gcc/DECISIONS.md would say so -- or by accident',
        );
    }

    public function test_a_value_nobody_declared_is_read_as_the_split_as_it_runs(): void
    {
        config()->set(WhatAReferralRewardPays::SETTING, 'one_figure_for_every_writer_please');

        $this->assertSame(WhatAReferralRewardPays::AS_EACH_WRITER_DOES_TODAY, WhatAReferralRewardPays::reading());
    }

    public function test_the_shared_writer_leaves_the_setting_in_the_ledger_on_a_sar_store(): void
    {
        $this->useMultiCurrencyWithSarDefault();
        $this->makeOrder(id: 100);

        OrderManager::generateReferBonusForFirstOrder(orderId: 100);

        $this->assertEqualsWithDelta(self::THE_SETTING_ITSELF, (float) $this->referralRows()->first()->credit, 0.000001);
    }

    /**
     * The split the platform came from, selected on purpose.
     *
     * It stopped being the default on 2026-12-21 and it did not stop being reachable, so this stays the record of what it pays: a
     * quarter of the figure the admin screen's own label promises. A case about the split says so in its first line; a case that
     * configures nothing is about what ships.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('theThreeSitesThatDivideTheSettingAgain')]
    public function test_put_back_the_split_a_site_that_hands_the_writer_the_stored_figure_leaves_a_quarter_of_it(string $deliver): void
    {
        config()->set(WhatAReferralRewardPays::SETTING, WhatAReferralRewardPays::AS_EACH_WRITER_DOES_TODAY);
        $this->useMultiCurrencyWithSarDefault();
        $this->makeOrder(id: 100, attributes: $this->undeliveredVendorOrder());

        $this->{$deliver}(100);

        $credit = (float) $this->referralRows(userId: null)->first()->credit;

        $this->assertEqualsWithDelta(self::THE_SETTING_ITSELF / self::SAR_PER_USD, $credit, 0.000001);
        $this->assertNotEqualsWithDelta(
            self::THE_SETTING_ITSELF,
            $credit,
            0.000001,
            'with the split selected, a site that pays the shared writer\'s figure has lost the reading this case records',
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('theThreeSitesThatDivideTheSettingAgain')]
    public function test_the_adopted_reading_pays_the_shared_writers_figure_at_every_site(string $deliver): void
    {
        config()->set(WhatAReferralRewardPays::SETTING, WhatAReferralRewardPays::ONE_FIGURE_FOR_EVERY_WRITER);
        $this->useMultiCurrencyWithSarDefault();
        $this->makeOrder(id: 100, attributes: $this->undeliveredVendorOrder());

        $this->{$deliver}(100);

        $rows = $this->referralRows(userId: null);

        $this->assertCount(1, $rows, 'one reward, whatever the reading');
        $this->assertSame(self::REFERRER_ID, (int) $rows[0]->user_id, 'the referrer, whatever the reading');
        $this->assertEqualsWithDelta(self::THE_SETTING_ITSELF, (float) $rows[0]->credit, 0.000001);
        $this->assertEqualsWithDelta(self::THE_SETTING_ITSELF, $this->walletBalance(self::REFERRER_ID), 0.000001);
    }

    public function test_the_adopted_reading_leaves_the_shared_writer_exactly_as_it_was(): void
    {
        config()->set(WhatAReferralRewardPays::SETTING, WhatAReferralRewardPays::ONE_FIGURE_FOR_EVERY_WRITER);
        $this->useMultiCurrencyWithSarDefault();
        $this->makeOrder(id: 100);

        OrderManager::generateReferBonusForFirstOrder(orderId: 100);

        $this->assertEqualsWithDelta(self::THE_SETTING_ITSELF, (float) $this->referralRows()->first()->credit, 0.000001);
    }

    /**
     * The courier's delivery, whose inline site is unreachable: `OrderManager::generateReferBonusForFirstOrder` runs before the inline
     * `CustomerManager` credit in that request, takes the grant row, and the inline call is answered `false` with nothing written. So
     * the figure is the shared writer's under BOTH readings, and the reading moves nothing there -- which is the measurement, and the
     * reason the provider above has three entries and not four.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('bothReadings')]
    public function test_the_couriers_delivery_already_pays_the_shared_writers_figure_under_either_reading(string $reading): void
    {
        config()->set(WhatAReferralRewardPays::SETTING, $reading);
        $this->useMultiCurrencyWithSarDefault();
        $this->makeOrder(id: 100, attributes: ['order_status' => 'out_for_delivery', 'delivery_man_id' => self::DELIVERY_MAN_ID]);

        $this->assertCount(0, $this->referralRows(userId: null), 'nothing is credited before the delivery');

        $this->deliverThroughDeliveryManApp(orderId: 100);

        $credits = $this->referralRows()->pluck('credit')->map(fn ($credit): float => round((float) $credit, 6))->all();

        $this->assertSame([self::THE_SETTING_ITSELF], $credits, 'the courier pays the shared writer, whatever the reading');
    }

    /** @return array<string, array{0: string}> */
    public static function bothReadings(): array
    {
        return [
            'the split as it runs' => [WhatAReferralRewardPays::AS_EACH_WRITER_DOES_TODAY],
            'one figure for every writer' => [WhatAReferralRewardPays::ONE_FIGURE_FOR_EVERY_WRITER],
        ];
    }

    /**
     * Every wallet credit the platform files as a referral reward asks this class what it pays, so a sixth site cannot be added
     * paying a figure nobody chose.
     *
     * The rule is mechanical and not a list of files: every mention of the reference `earned_by_referral` under `app` whose
     * surrounding call credits a wallet must name the reader. A mention that credits nothing is a wallet statement's own filter
     * (`UserWalletController`, both versions) and is skipped by that test, not by being named here. Measured on 2026-12-13: five
     * credits in four files, which are the five sites of the class docblock's table. Two of the five pass their reference as a
     * named argument on a line of its own, which is why the window and not the line is what is read, and the five reach the one
     * locked writer (`CustomerWalletWriter`) through THREE entry points -- `CustomerManager::create_wallet_transaction`,
     * `OrderManager::createWalletTransaction` and `WalletTransactionRepository::addWalletTransaction` -- which is why the credit
     * is recognised by the shape of the name and not by a list of three.
     */
    public function test_every_referral_credit_in_the_tree_asks_what_the_reward_pays(): void
    {
        $credits = [];

        foreach (explode("\n", trim((string) shell_exec('cd ' . escapeshellarg(base_path()) . " && git grep -n 'earned_by_referral' -- app"))) as $hit) {
            [$file, $line] = array_pad(explode(':', $hit, 3), 2, '');

            if ($file === '' || !is_numeric($line)) {
                continue;
            }

            $window = $this->linesAround(file: $file, line: (int) $line, either_side: 12);

            if (preg_match('/\w*[Ww]allet_?[Tt]ransaction\(/', $window) === 1) {
                $credits[$file . ':' . $line] = $window;
            }
        }

        $this->assertCount(5, $credits, 'the five referral credits of the table in ' . WhatAReferralRewardPays::class
            . ', found at ' . implode(', ', array_keys($credits)));

        foreach ($credits as $where => $window) {
            $this->assertStringContainsString(
                'WhatAReferralRewardPays::amountFor',
                $window,
                $where . ' credits a referral reward and decides its own figure instead of asking the reader',
            );
        }
    }

    /** The source around one line, which is what a call spanning several lines has to be read as. */
    private function linesAround(string $file, int $line, int $either_side): string
    {
        $lines = explode("\n", (string) file_get_contents(base_path($file)));
        $from = max(0, $line - 1 - $either_side);

        return implode("\n", array_slice($lines, $from, $either_side * 2 + 1));
    }

    /**
     * The whole reason no shipped installation moves when the owner answers: on a single-currency store the rate is 1, so the
     * multiplication the shared writer does and the one the reading would add are both the identity.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('theThreeSitesThatDivideTheSettingAgain')]
    public function test_the_two_readings_agree_on_a_single_currency_store(string $deliver): void
    {
        $this->makeOrder(id: 100, attributes: $this->undeliveredVendorOrder());
        $this->{$deliver}(100);
        $underTheDefault = (float) $this->referralRows(userId: null)->first()->credit;

        $this->assertEqualsWithDelta(self::THE_SETTING_ITSELF, $underTheDefault, 0.000001);

        config()->set(WhatAReferralRewardPays::SETTING, WhatAReferralRewardPays::ONE_FIGURE_FOR_EVERY_WRITER);

        $this->assertEqualsWithDelta(
            $underTheDefault,
            (float) WhatAReferralRewardPays::amountFor(site: WhatAReferralRewardPays::VENDOR_PANEL, setting: self::THE_SETTING_ITSELF),
            0.000001,
            'a single-currency store has a rate of 1, so adopting the reading must move no figure at all',
        );
    }
}
