<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * One reader answers "is this an offline payment method the platform offers customers", and every surface that records such a payment
 * ACTS on its answer (D2-17, H1-14's rule one surface further on).
 *
 * An offline payment is a claim the customer makes and somebody else checks against the bank, so the stored record is the payment: the
 * method's name and the fields the admin asked for are the whole of what an admin has to verify against. Five surfaces built the same
 * question by hand -- `OfflinePaymentMethod::where(['id' => $request['method_id'], 'status' => 1])` -- and four of them then wrote
 * `if (isset($method))` and carried on when the id named none, which is how an order could be placed with an EMPTY offline block, and how
 * a due payment could be recorded as made by `offline_payment` with no method, no reference and no note, pushed to the seller and shown to
 * the customer as `payment_successful`.
 *
 * It is pinned as a SHAPE because every instance was the same four lines copied, and a sixth surface would copy them again: the question
 * lives in `OfferedOfflinePaymentMethod`, the admin screens that MANAGE the methods are deliberately outside this rule (they must see a
 * switched-off method to switch it on), and nothing else under `app/` asks the database this question itself.
 */
class AnOfflinePaymentNamesAnOfferedMethodTest extends TestCase
{
    private const READER = 'app/Services/Payments/OfferedOfflinePaymentMethod.php';

    /** Every surface that reads one offline method, with how many times it asks the one reader (the website also has its preview). */
    private const RECORDERS = [
        'app/Http/Controllers/Customer/PaymentController.php' => 1,
        'app/Http/Controllers/RestAPI/v1/OrderEditController.php' => 1,
        'app/Http/Controllers/RestAPI/v1/OrderController.php' => 1,
        'app/Http/Controllers/Web/WebController.php' => 2,
    ];

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private function sourceOf(string $relative): string
    {
        $path = $this->root() . DIRECTORY_SEPARATOR . $relative;
        $this->assertFileExists($path, $relative . ' is where an offline payment is recorded');

        return (string) file_get_contents($path);
    }

    public function test_every_surface_that_records_an_offline_payment_asks_the_one_reader(): void
    {
        foreach (self::RECORDERS as $file => $timesItAsks) {
            $source = $this->sourceOf($file);

            $this->assertStringContainsString(
                'OfferedOfflinePaymentMethod',
                $source,
                $file . ' does not name the one reader at all',
            );
            $this->assertSame(
                $timesItAsks,
                substr_count($source, '->offered('),
                $file . ' asks the one reader for every offline method it reads',
            );
            $this->assertStringNotContainsString(
                "OfflinePaymentMethod::where(['id' => \$request['method_id'], 'status' => 1])",
                $source,
                $file . ' builds the question by hand again',
            );
        }
    }

    public function test_no_surface_carries_on_when_the_id_names_no_offered_method(): void
    {
        foreach (array_keys(self::RECORDERS) as $file) {
            $source = $this->sourceOf($file);

            $this->assertStringNotContainsString(
                'if (isset($method)) {',
                $source,
                $file . ' still treats "no such method" as something to skip over rather than refuse',
            );
        }
    }

    public function test_only_the_reader_asks_the_database_which_methods_are_offered(): void
    {
        $asksByHand = [];

        foreach ($this->filesUnder($this->root() . '/app') as $path) {
            $relative = ltrim(str_replace($this->root(), '', $path), DIRECTORY_SEPARATOR);

            if ($relative === self::READER || str_starts_with($relative, 'app/Http/Controllers/Admin')) {
                continue;
            }

            $source = (string) file_get_contents($path);

            if (preg_match('/OfflinePaymentMethod::(where|query)/', $source) === 1) {
                $asksByHand[] = $relative;
            }
        }

        $this->assertSame([], $asksByHand, 'these ask the database which offline methods are offered instead of the one reader');
    }

    public function test_the_rule_is_the_admins_switch_and_the_fields_come_from_the_method(): void
    {
        $source = $this->sourceOf(self::READER);

        $this->assertStringContainsString("OFFERED_TO_CUSTOMERS = ['status' => 1]", $source, 'the rule is the switch every list reads');
        $this->assertStringContainsString('PlainRowId::in($methodId)', $source, 'an id that is not an id finds nothing');
        $this->assertStringContainsString("array_column((array) \$method->method_informations, 'customer_input')", $source, 'the fields come from the method');
    }

    /** @return list<string> */
    private function filesUnder(string $directory): array
    {
        $files = [];
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));

        foreach ($items as $item) {
            if ($item->isFile() && $item->getExtension() === 'php') {
                $files[] = $item->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
