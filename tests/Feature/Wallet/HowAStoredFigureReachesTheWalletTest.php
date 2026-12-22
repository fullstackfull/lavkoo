<?php

namespace Tests\Feature\Wallet;

use App\Http\Controllers\Admin\Customer\CustomerWalletController;
use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\Customer\WalletMinorUnit;
use App\Services\Customer\WalletPosting;
use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\TokenStream;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;
use UnhandledMatchError;

/**
 * The one setting that says how a figure the platform stores reaches a customer's wallet, and which path each of its readings covers (e:396).
 *
 * The class is asked directly here, because its two claims about a store of one currency are about EVERY amount and not about one: what
 * ships moves nothing there, and the reading that does not ship moves less than one unit of the last decimal shown. Each path through its
 * own screen, service or endpoint, with the ledger row and the other side of the books, is in {@see AnOrderEditReachesTheWalletAsStoredTest},
 * {@see \Tests\Feature\Refund\TheRefundDeskCreditsTheStoredAmountTest}, {@see \Tests\Feature\Referral\EveryReferralWriterPaysOneFigureTest}
 * and {@see \Tests\Feature\Loyalty\PointsReachTheWalletAsStoredTest}; the three credits of e:397 side by side are in
 * {@see PointsARefundAndAReferralAreOneFigureTest}.
 *
 * The figure is **33.3355** and the store of several currencies sells in dirhams at **3.6725**, because there every path's own conversion
 * leaves a figure of its own: the bare division 9.08, the floor at two decimals 33.3342, and the points' rounded rate 33.3128. At the riyal's
 * 3.75 the last of the three is an identity and a reading that left it out would look right.
 */
class HowAStoredFigureReachesTheWalletTest extends TestCase
{
    private const STORED = 33.3355;

    private const DIRHAMS_PER_DOLLAR = 3.6725;

    /** Each path, and the kind of ledger row it writes. */
    private const PATHS = [
        HowAStoredFigureReachesTheWallet::ORDER_EDIT_RETURN => 'return_order_amount_by_admin',
        HowAStoredFigureReachesTheWallet::ORDER_EDIT_DUE => 'due_payment_for_order',
        HowAStoredFigureReachesTheWallet::REFUND_DESK => 'order_refund',
        HowAStoredFigureReachesTheWallet::REFERRAL_REWARD => 'add_fund_by_admin',
        HowAStoredFigureReachesTheWallet::LOYALTY_POINTS => 'loyalty_point',
    ];

    /** The paths that multiply through the decimals the shop shows before the writer divides. */
    private const PATHS_WITH_A_FLOOR = [HowAStoredFigureReachesTheWallet::REFUND_DESK, HowAStoredFigureReachesTheWallet::REFERRAL_REWARD];

    private const READINGS = [
        HowAStoredFigureReachesTheWallet::AS_EACH_PATH_DOES_TODAY,
        HowAStoredFigureReachesTheWallet::ORDER_EDITS_AS_STORED,
        HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        WalletTables::reset();
        WalletTables::setSetting('decimal_point_settings', '2');
        WalletTables::setSetting('currency_model', 'single_currency');
    }

    protected function tearDown(): void
    {
        WalletTables::drop();

        parent::tearDown();
    }

    // ---------------------------------------------------------------- the readings

    public function test_as_it_ships_the_two_movements_of_an_order_edit_are_what_goes_in_as_stored(): void
    {
        $this->assertSame(
            HowAStoredFigureReachesTheWallet::ORDER_EDITS_AS_STORED,
            HowAStoredFigureReachesTheWallet::reading(),
            'docs/gcc/DECISIONS.md records why this reading is in force; if another one is, either that record says so or it was an accident',
        );
    }

    /** @return array<string, array{string, list<string>}> */
    public static function whatEachReadingCovers(): array
    {
        return [
            'as each path does today' => ['as_each_path_does_today', []],
            'the order edits as stored' => ['order_edits_as_stored', ['order_edit_return', 'order_edit_due']],
            'every path as stored' => [
                'every_path_as_stored',
                ['order_edit_return', 'order_edit_due', 'refund_desk', 'referral_reward', 'loyalty_points'],
            ],
        ];
    }

    /** @param list<string> $goInAsStored */
    #[DataProvider('whatEachReadingCovers')]
    public function test_each_reading_covers_the_paths_it_names_and_leaves_the_others_their_own_conversion(string $reading, array $goInAsStored): void
    {
        WalletTables::sellIn(code: 'AED', perDollar: self::DIRHAMS_PER_DOLLAR);
        config([HowAStoredFigureReachesTheWallet::SETTING => $reading]);
        $ownConversion = [
            'order_edit_return' => self::STORED / self::DIRHAMS_PER_DOLLAR,
            'order_edit_due' => self::STORED / self::DIRHAMS_PER_DOLLAR,
            'refund_desk' => 122.42 / self::DIRHAMS_PER_DOLLAR,
            'referral_reward' => 122.42 / self::DIRHAMS_PER_DOLLAR,
            'loyalty_points' => self::STORED * 3.67 / self::DIRHAMS_PER_DOLLAR,
        ];

        foreach (array_keys(self::PATHS) as $path) {
            $moved = $this->whatTheSettingInForceMoves($path, self::STORED);

            if (in_array($path, $goInAsStored, true)) {
                $this->assertSame(self::STORED, $moved, "{$path} goes in as it is stored");
            } else {
                $this->assertEqualsWithDelta($ownConversion[$path], $moved, 0.000000001, "{$path} converts as it always has");
            }
        }
    }

    /** @return array<string, array{mixed}> */
    public static function valuesNobodyDeclared(): array
    {
        return [
            'a letter missing' => ['order_edits_as_stord'],
            'the wrong case' => ['Every_Path_As_Stored'],
            'an empty line in the environment file' => [''],
            'no value at all' => [null],
            'a switch turned on' => [true],
        ];
    }

    #[DataProvider('valuesNobodyDeclared')]
    public function test_a_value_nobody_declared_moves_what_every_path_moves_today(mixed $value): void
    {
        WalletTables::sellIn(code: 'AED', perDollar: self::DIRHAMS_PER_DOLLAR);
        config([HowAStoredFigureReachesTheWallet::SETTING => $value]);

        $this->assertSame(HowAStoredFigureReachesTheWallet::AS_EACH_PATH_DOES_TODAY, HowAStoredFigureReachesTheWallet::reading());
        $this->assertEqualsWithDelta(
            self::STORED / self::DIRHAMS_PER_DOLLAR,
            $this->whatTheSettingInForceMoves(HowAStoredFigureReachesTheWallet::ORDER_EDIT_RETURN, self::STORED),
            0.000000001,
            'and the money follows the name: an order edit is divided as it always was',
        );
    }

    public function test_a_path_nobody_named_is_refused_rather_than_given_a_conversion(): void
    {
        foreach (self::READINGS as $reading) {
            config([HowAStoredFigureReachesTheWallet::SETTING => $reading]);

            try {
                HowAStoredFigureReachesTheWallet::posting(path: 'gift_card', transactionType: 'order_refund', storedFigure: self::STORED);
                $this->fail("under {$reading} a path nobody named was given a figure");
            } catch (UnhandledMatchError) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // ---------------------------------------------------------------- a store of one currency

    /**
     * Why the shipped reading may be in force: in a store that sells in one currency the rate is one, so the figure as it stands and the
     * figure the writer divides are the same double, for every path, whatever the operator chose to show.
     */
    public function test_in_a_store_of_one_currency_what_ships_moves_exactly_what_was_moved_before_it(): void
    {
        $compared = 0;
        $moved = [];

        foreach (['0', '1', '2', '3', '4', null] as $decimalsShown) {
            $this->showDecimals($decimalsShown);
            foreach (self::PATHS as $path => $transactionType) {
                foreach (self::aSpreadOfAmounts() as $amount) {
                    $today = $this->postingUnder(HowAStoredFigureReachesTheWallet::AS_EACH_PATH_DOES_TODAY, $path, $amount);
                    $asItShips = $this->postingUnder(HowAStoredFigureReachesTheWallet::ORDER_EDITS_AS_STORED, $path, $amount);
                    $compared++;
                    if ($this->whatItSays($asItShips) !== $this->whatItSays($today)) {
                        $moved[] = "{$path} of {$amount} with " . ($decimalsShown ?? 'no') . ' decimals';
                    }
                }
            }
        }

        $this->assertSame([], $moved, 'a store of one currency must not see that this setting exists');
        $this->assertGreaterThan(5000, $compared, 'the sweep compared next to nothing');
    }

    /**
     * And why the third reading may not: a store of one currency takes the floor too. The refund and the reward lose whatever is finer than
     * the decimals shown, which this reading gives back, so an amount those decimals can hold does not move and no other moves by a whole
     * unit of the last of them.
     */
    public function test_in_a_store_of_one_currency_the_reading_that_does_not_ship_adds_less_than_one_unit_of_the_last_decimal_shown(): void
    {
        foreach ([0, 1, 2, 3] as $decimalsShown) {
            $this->showDecimals((string) $decimalsShown);
            $oneUnit = 10 ** -$decimalsShown;
            $wrong = [];
            $added = 0;

            foreach (array_keys(self::PATHS) as $path) {
                $hasAFloor = in_array($path, self::PATHS_WITH_A_FLOOR, true);
                foreach (self::aSpreadOfAmounts() as $amount) {
                    $today = $this->amountOf($this->postingUnder(HowAStoredFigureReachesTheWallet::AS_EACH_PATH_DOES_TODAY, $path, $amount));
                    $asStored = $this->amountOf($this->postingUnder(HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED, $path, $amount));
                    $isHeldByTheDecimalsShown = abs(round($amount, $decimalsShown) - $amount) < 0.0000001;
                    $mayBeAdded = $hasAFloor && !$isHeldByTheDecimalsShown;

                    $isAdded = $asStored > $today && $asStored - $today < $oneUnit;
                    $isUnmoved = abs($asStored - $today) < 0.0000001;

                    if ($asStored !== $amount || !($mayBeAdded ? $isAdded : $isUnmoved)) {
                        $wrong[] = "{$path} of {$amount} at {$decimalsShown} decimals: {$today} today, {$asStored} as stored";
                    }
                    $added += (int) $mayBeAdded;
                }
            }

            $this->assertSame([], $wrong);
            $this->assertGreaterThan(100, $added, "hardly an amount of the spread is finer than {$decimalsShown} decimals");
        }
    }

    // ---------------------------------------------------------------- the market's smallest coin

    /** Off as it ships. On, and with no storefront serving the request, a credit is counted at two places whichever way it came in. */
    public function test_a_credit_is_counted_in_the_smallest_coin_under_every_reading(): void
    {
        $credits = array_diff_key(self::PATHS, [HowAStoredFigureReachesTheWallet::ORDER_EDIT_DUE => true]);

        foreach (self::READINGS as $reading) {
            foreach ($credits as $path => $transactionType) {
                config([WalletMinorUnit::CREDITS_SWITCH => false]);
                $unrounded = $this->postingUnder($reading, $path, 33.3385)->credit;
                config([WalletMinorUnit::CREDITS_SWITCH => true]);
                $rounded = $this->postingUnder($reading, $path, 33.3385)->credit;

                $this->assertSame(round($unrounded, 2), $rounded, "{$path} under {$reading}");
            }
        }

        $refund = $this->postingUnder(HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED, HowAStoredFigureReachesTheWallet::REFUND_DESK, 33.3385);
        $this->assertSame(33.34, $refund->credit, 'the stored figure itself is what is rounded, half up, and not what the floor left of it');
    }

    // ---------------------------------------------------------------- the census

    /**
     * Every place that has the writer divide an amount, and why that amount is money in the store's own currency and not a stored figure.
     *
     * A key is a method, or a class where any of its methods may. What is not here is the finding: a new path that holds a stored figure
     * belongs in {@see HowAStoredFigureReachesTheWallet}, and one that holds money in the store's currency is added with its reason. A
     * line whose call has gone costs nothing and is not an error.
     *
     * @var array<string, string>
     */
    private const HAS_THE_WRITER_DIVIDE = [
        'App\Services\Customer\HowAStoredFigureReachesTheWallet::posting' => 'the class that decides, for a path its reading leaves alone',
        'App\Services\Customer\WalletPosting::ofPoints' => 'points under a rule that counts them in the money of the store',
        'App\Services\Customer\CustomerWalletWriter::record' => 'an entry point: its caller is what is judged',
        'App\Utils\CustomerManager::whatThisMovementIs' => 'an entry point: its caller is what is judged',
        'App\Traits\CustomerTrait::createWalletTransaction' => 'an entry point: its caller is what is judged',
        'App\Utils\OrderManager::createWalletTransaction' => 'an entry point no live caller reaches',
        'App\Repositories\WalletTransactionRepository::addWalletTransaction' => 'an entry point no live caller reaches',
        'App\Services\Referral\WhatAReferralRewardPays::postingFor' => "the raw setting, for as long as that class's own setting keeps the sites apart",
        'App\Services\RefundStatusService::whatTheRefundGivesBack' => 'a share of the original payment, in the money it was taken in',
        'App\Services\Pos\TillSaleWriter' => "a till's total, which is worked out in the money the till charges in",
        'App\Http\Controllers\RestAPI\v3\seller\POSController' => "a till's total, which is worked out in the money the till charges in",
        'App\Http\Controllers\Admin\Customer\CustomerWalletController::addFund' => 'what an administrator typed, in the store\'s money',
        'App\Http\Controllers\RestAPI\v1\UserLoyaltyController::loyalty_exchange_currency' => 'a count of points, not an amount yet',
        'App\Http\Controllers\Web\UserLoyaltyController::getLoyaltyExchangeCurrency' => 'a count of points, not an amount yet',
        'App\Http\Controllers\Admin\Order\OrderController::updateStatus' => 'the refund of a cancelled order, which has a class of its own',
        'App\Http\Controllers\Vendor\Order\OrderController::updateStatus' => 'the refund of a cancelled order, which has a class of its own',
        'App\Services\Refund\WhenACancellationRefundsTheWallet' => 'the class of its own',
        'Database\Seeders\GccStagingSeeder::createWallets' => "what an administrator's credit of 150 would write",
    ];

    /** The names the shared write is still called by, whose amount is divided unless the caller says it is stored already. */
    private const ENTRY_POINTS = ['create_wallet_transaction', 'createWalletTransaction', 'addWalletTransaction'];

    /** What puts the rate into a figure before the writer takes it out again. */
    private const PUTS_THE_RATE_IN = ['usdToDefaultCurrency', 'usdAmountInDefaultCurrency', 'defaultCurrencyRate'];

    public function test_no_path_has_the_writer_divide_a_stored_figure_behind_this_class(): void
    {
        $places = $this->placesThatHaveTheWriterDivide();
        $unnamed = array_filter(array_keys($places), static fn (string $place): bool => !isset(self::HAS_THE_WRITER_DIVIDE[$place])
            && !isset(self::HAS_THE_WRITER_DIVIDE[strstr($place, '::', true) ?: $place]));

        $this->assertSame([], array_values($unnamed), 'these places hand the wallet an amount to be divided by the rate. A figure the platform '
            . 'stores goes through ' . HowAStoredFigureReachesTheWallet::class . "; money in the store's own currency is named above with its reason");

        foreach ([HowAStoredFigureReachesTheWallet::class . '::posting', CustomerWalletController::class . '::addFund'] as $known) {
            $this->assertArrayHasKey($known, $places, 'the reader has stopped seeing a place that is known to be there');
        }
    }

    /**
     * The pair e:396 is about: multiplied by the rate on its way in, so that the writer's division undoes it. The whole method is read and not
     * only the call, because the top-up multiplied three lines above the write it was handing the figure to.
     */
    public function test_no_method_multiplies_an_amount_by_the_rate_and_then_has_the_writer_divide_it(): void
    {
        $this->assertSame([], array_filter($this->placesThatHaveTheWriterDivide()), 'converted twice: by these calls, and then by the writer');
    }

    /** Which reading covers which path is this class's alone: a call site that asked for the reading would be a second answer to it. */
    public function test_no_other_class_asks_which_reading_is_in_force(): void
    {
        $asking = '/HowAStoredFigureReachesTheWallet::(reading|SETTING|\w+_AS_STORED|AS_EACH_PATH)|how_a_stored_figure_reaches_the_wallet/';

        $this->assertSame(['app/Services/Customer/HowAStoredFigureReachesTheWallet.php'], array_keys($this->sourcesNaming($asking)));
    }

    /** @return array<string, list<string>> every method that has the writer divide an amount, with the calls in it that put the rate in first */
    private function placesThatHaveTheWriterDivide(): array
    {
        $places = [];

        foreach ($this->sourcesNaming('/WalletPosting|CustomerWalletWriter|' . implode('|', self::ENTRY_POINTS) . '/') as $file => $source) {
            $stream = TokenStream::of($source, $file);
            $calls = array_filter(array_keys($stream->tokens), static fn (int $index): bool => $stream->id($index) === T_STRING
                && $stream->text($index + 1) === '(' && $stream->id($index - 1) !== T_FUNCTION);

            foreach ($calls as $index) {
                if ($this->hasTheWriterDivide($stream, $index)) {
                    $places[$stream->tokens[$index]['owner']] = [];
                }
            }
            foreach ($calls as $index) {
                if (isset($places[$stream->tokens[$index]['owner']]) && in_array($stream->text($index), self::PUTS_THE_RATE_IN, true)) {
                    $places[$stream->tokens[$index]['owner']][] = $stream->text($index);
                }
            }
        }

        return $places;
    }

    private function hasTheWriterDivide(TokenStream $stream, int $index): bool
    {
        return match (true) {
            $stream->text($index) === 'of' => $stream->isStaticReferenceTo($index - 2, ['WalletPosting']),
            $stream->text($index) === 'record' => $stream->isStaticReferenceTo($index - 2, ['CustomerWalletWriter']),
            in_array($stream->text($index), self::ENTRY_POINTS, true) => !$this->saysItsAmountIsStoredAlready($stream, $index + 1),
            default => false,
        };
    }

    /** The checkout, and nobody else: it hands `amountInUsd` over with its figure, which is then not divided. */
    private function saysItsAmountIsStoredAlready(TokenStream $stream, int $open): bool
    {
        $arguments = array_slice($stream->tokens, $open, $stream->closingParenthesis($open) - $open);

        return in_array('amountInUsd', array_column($arguments, 'text'), true);
    }

    /** @return array<string, string> the source of every file the pattern is found in, by its path from the root */
    private function sourcesNaming(string $pattern): array
    {
        $sources = [];

        foreach (['app', 'Modules', 'database', 'routes'] as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS)) as $file) {
                $source = $file->getExtension() === 'php' ? (string) file_get_contents($file->getPathname()) : '';
                if (preg_match($pattern, $source) === 1) {
                    $sources[str_replace(base_path() . '/', '', $file->getPathname())] = $source;
                }
            }
        }

        return $sources;
    }

    // ---------------------------------------------------------------- the worlds

    /** @return list<float> figures a price, a coupon's share and a tax leave behind, and a run of awkward ones between them */
    private static function aSpreadOfAmounts(): array
    {
        $amounts = [0.0, 0.0001, 0.01, 0.1, 1 / 3, 0.58, 2 / 3, 1.0, 4.35, 10.01, 10.0155, 26.6666, 33.3355, 100.0, 100.5, 1234.567891, 99999.99];

        for ($step = 1; $step <= 183; $step++) {
            $amounts[] = $step * 7.193 / 1.3;
        }

        return $amounts;
    }

    private function showDecimals(?string $decimals): void
    {
        if ($decimals !== null) {
            WalletTables::setSetting('decimal_point_settings', $decimals);

            return;
        }

        DB::table('business_settings')->where('type', 'decimal_point_settings')->delete();
        Cache::flush();
    }

    private function postingUnder(string $reading, string $path, float $amount): WalletPosting
    {
        config([HowAStoredFigureReachesTheWallet::SETTING => $reading]);

        return HowAStoredFigureReachesTheWallet::posting(path: $path, transactionType: self::PATHS[$path], storedFigure: $amount);
    }

    private function whatTheSettingInForceMoves(string $path, float $amount): float
    {
        return $this->amountOf(HowAStoredFigureReachesTheWallet::posting(path: $path, transactionType: self::PATHS[$path], storedFigure: $amount));
    }

    private function amountOf(WalletPosting $posting): float
    {
        return $posting->credit + $posting->debit;
    }

    /** @return array<string, mixed> everything the writer reads off a posting, so two that say the same write the same row */
    private function whatItSays(WalletPosting $posting): array
    {
        return get_object_vars($posting);
    }
}
