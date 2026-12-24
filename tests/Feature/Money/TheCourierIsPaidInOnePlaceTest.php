<?php

namespace Tests\Feature\Money;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The rule the six delivered screens are held to, read from their own source: claim the move, then hand the courier's pay to the one
 * service that writes it.
 *
 * Each of them used to carry its own copy of the same twenty lines -- read the wallet, add the charge in PHP, write it back, file a ledger
 * row -- and the copies had already drifted. Four added to the balances, one SET them to this order's figures and wiped everything the
 * courier had earned and was holding, and the courier's own app filed no ledger row at all. Six copies of one piece of arithmetic is how
 * that happens, so what this file pins is that there is one copy left.
 *
 * tests/Feature/Wallet/ADeliveryPaysTheCourierOnceTest.php drives all six handlers and measures the money; this says a seventh screen
 * cannot quietly grow its own arithmetic again, and that none of the six can pay before it has claimed.
 */
class TheCourierIsPaidInOnePlaceTest extends TestCase
{
    /** The one place a delivery's pay is worked out and written. */
    private const THE_ONE_PLACE_THAT_PAYS = 'app/Services/DeliveryManWalletService.php';

    private const THE_CREDIT = 'creditTheDelivery(';

    /** The conditional write that moves an order's status, as a CALL: a comment that names it claims nothing. */
    private const THE_CLAIM = '->claimOrderStatus(';

    /** How a screen claims a move: by itself, or through the one service that claims it and pays back what a cancellation owes. */
    private const THE_CLAIMS = [self::THE_CLAIM, '->claimAndPay(', '->claimAMoveThatPays('];

    private const THE_SERVICE_THAT_CLAIMS_FOR_A_SCREEN = 'app/Services/Refund/CancellationRefund.php';

    /** How a delivery's ledger row is filed, wherever it is filed from. */
    private const FILES_A_DELIVERY_ROW = "transactionType: 'deliveryman_charge'";

    /**
     * Every screen that marks an order delivered and pays the courier for it.
     *
     * @return array<string, array{0: string}>
     */
    public static function everySurfaceThatPaysACourier(): array
    {
        return [
            'the admin panel' => ['app/Http/Controllers/Admin/Order/OrderController.php'],
            'the vendor panel' => ['app/Http/Controllers/Vendor/Order/OrderController.php'],
            'the older seller app' => ['app/Http/Controllers/RestAPI/v2/seller/OrderController.php'],
            'the seller app' => ['app/Http/Controllers/RestAPI/v3/seller/OrderController.php'],
            "the courier's own app" => ['app/Http/Controllers/RestAPI/v2/delivery_man/DeliveryManController.php'],
        ];
    }

    #[DataProvider('everySurfaceThatPaysACourier')]
    public function test_every_surface_hands_the_delivery_to_the_one_credit(string $surface): void
    {
        $this->assertStringContainsString(
            self::THE_CREDIT,
            $this->sourceOf($surface),
            $surface . ' pays a courier for a delivery without handing it to ' . self::THE_ONE_PLACE_THAT_PAYS,
        );
    }

    /** A screen that pays before it claims is a screen that pays twice, whatever it checked first. */
    #[DataProvider('everySurfaceThatPaysACourier')]
    public function test_every_surface_claims_the_move_before_it_pays_for_it(string $surface): void
    {
        $source = $this->sourceOf($surface);
        $claimedAt = array_filter(array_map(static fn (string $claim): int|false => strpos($source, $claim), self::THE_CLAIMS), is_int(...));
        $paidAt = strpos($source, self::THE_CREDIT);

        $this->assertNotSame([], $claimedAt, $surface . ' pays a delivery and never claims the move that pays it');
        $this->assertIsInt($paidAt, $surface . ' does not pay a delivery at all');
        $this->assertLessThan($paidAt, min($claimedAt), $surface . ' pays the courier before it has claimed the move to delivered');
    }

    /** What a panel is given back as claimed has to be the same conditional write, or the panels would have stopped claiming at all. */
    public function test_the_service_a_screen_claims_through_makes_that_claim_itself(): void
    {
        $this->assertStringContainsString(self::THE_CLAIM, $this->sourceOf(self::THE_SERVICE_THAT_CLAIMS_FOR_A_SCREEN));
    }

    #[DataProvider('everySurfaceThatPaysACourier')]
    public function test_no_surface_works_out_a_couriers_balance_for_itself(string $surface): void
    {
        $this->assertSame(
            [],
            $this->statementsThatMoveACouriersWallet($this->sourceOf($surface)),
            $surface . ' writes a courier\'s balance itself instead of handing the delivery to ' . self::THE_ONE_PLACE_THAT_PAYS,
        );
    }

    #[DataProvider('everySurfaceThatPaysACourier')]
    public function test_no_surface_files_a_delivery_in_the_ledger_for_itself(string $surface): void
    {
        $source = $this->sourceOf($surface);

        foreach (['DeliveryManTransaction::create', 'deliveryManTransactionRepo->add', 'getDeliveryManTransactionData'] as $filing) {
            $this->assertStringNotContainsString(
                $filing,
                $source,
                $surface . ' files a courier\'s ledger row itself, so the row and the balance it belongs to are two writes again',
            );
        }
    }

    /** The row and the two balances are one write, and the balance they are added to is read under that write's own lock. */
    public function test_the_one_place_that_pays_reads_the_wallet_under_its_own_lock(): void
    {
        $credit = $this->theCreditItself();

        $this->assertStringContainsString('DB::transaction(', $credit, 'the ledger row and the balances must stand or fall together');
        $this->assertStringContainsString('lockForUpdate()', $credit, 'a balance read with nothing holding it is the defect itself');
        $this->assertStringNotContainsString('$request', $credit, 'the credit is handed its figures in base money and reads no request');
    }

    /** And the balances are added to, never set: the SET is what erased 2,000 of collected cash on one delivery. */
    public function test_the_one_place_that_pays_adds_to_what_is_there(): void
    {
        $credit = $this->theCreditItself();

        foreach (['current_balance', 'cash_in_hand'] as $column) {
            $this->assertMatchesRegularExpression(
                "/'" . $column . "' => self::add\(/",
                $credit,
                $column . ' must be added to, not replaced',
            );
        }
    }

    public function test_a_deliverys_ledger_row_is_filed_in_one_place(): void
    {
        $filedBy = [];

        foreach ($this->everyPhpFileUnderApp() as $file) {
            if (str_contains((string) file_get_contents($file), self::FILES_A_DELIVERY_ROW)) {
                $filedBy[] = str_replace(base_path() . '/', '', $file);
            }
        }

        $this->assertSame([self::THE_ONE_PLACE_THAT_PAYS], $filedBy, 'a delivery is filed in the courier\'s ledger from one place only');
    }

    /** The body of the credit, to the next method. */
    private function theCreditItself(): string
    {
        $source = $this->sourceOf(self::THE_ONE_PLACE_THAT_PAYS);
        $from = strpos($source, 'public function creditTheDelivery');
        $this->assertIsInt($from, self::THE_ONE_PLACE_THAT_PAYS . ' should hold the one credit a delivery pays');

        $to = strpos($source, "\n    public function ", $from + 1);

        return $to === false ? substr($source, $from) : substr($source, $from, $to - $from);
    }

    /**
     * Each statement in which a courier's balance gains value -- written as `+=`, as a bare `+`, or through `PreciseNumber::add()`.
     *
     * @return list<string>
     */
    private function statementsThatMoveACouriersWallet(string $source): array
    {
        $statements = [];

        foreach (explode(';', $source) as $statement) {
            if (!str_contains($statement, 'current_balance') && !str_contains($statement, 'cash_in_hand')) {
                continue;
            }

            $credits = str_contains($statement, '+=')
                || str_contains($statement, 'add(')
                || preg_match('/(current_balance|cash_in_hand)[^;]{0,40}\]\s*\+\s|\b(current_balance|cash_in_hand)\'\]\s*\+\s/', $statement) === 1;

            if (!$credits) {
                continue;
            }

            $statements[] = trim(preg_replace('/\s+/', ' ', $statement) ?? '');
        }

        return $statements;
    }

    private function sourceOf(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    /** @return list<string> */
    private function everyPhpFileUnderApp(): array
    {
        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'))) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
