<?php

namespace Tests\Feature\Orders;

use App\Models\Admin;
use App\Models\Shop;
use App\Services\Documents\PapersOfOrders;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffReportWorld;
use Tests\Support\ReadsPdfText;
use Tests\TestCase;

/** The orders ticked in the list are printed in one file: each on a sheet of its own, and only those. */
final class ThePapersOfManyOrdersTest extends TestCase
{
    use BuildsStaffReportWorld;
    use ReadsPdfText;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildStaffReportTables();
        $this->insertStaffProduct(id: 1, country: 'SA');
        foreach ([101 => 'Layan Omar', 102 => 'Sami Said', 103 => 'Not Ticked'] as $id => $name) {
            $this->insertStaffOrder(id: $id, products: [1], extra: ['order_status' => 'processing', 'payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'seller_is' => 'admin', 'shipping_address_data' => json_encode([
                'contact_person_name' => $name, 'phone' => '0500000000', 'address' => 'Example street 1', 'city' => 'Jeddah', 'zip' => '1',
            ])]);
        }
        Cache::put(CACHE_IN_HOUSE_SHOP_TABLE, (new Shop())->forceFill(['name' => 'The shop', 'address' => 'Jeddah', 'contact' => '1']));
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1, 'status' => 1]), 'admin');
    }

    /** @return array<string, array{string}> */
    public static function kinds(): array
    {
        return array_combine(PapersOfOrders::KINDS, array_map(static fn (string $kind): array => [$kind], PapersOfOrders::KINDS));
    }

    #[DataProvider('kinds')]
    public function test_every_ticked_order_has_its_sheet_and_no_other_order(string $kind): void
    {
        $pdf = (string) $this->papers(kind: $kind, ids: [102, 101])->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();

        $this->assertSame(2, preg_match_all('#/Type\s*/Page\b#', $pdf));
        if ($kind !== PapersOfOrders::INVOICES) {
            $text = $this->textOfPdf($pdf);
            $this->assertStringContainsString('Layan Omar', $text);
            $this->assertStringContainsString('Sami Said', $text);
            $this->assertStringNotContainsString('Not Ticked', $text);
        }
    }

    public function test_a_slip_names_no_price_of_a_line(): void
    {
        DB::table('order_details')->where('order_id', 101)->update(['price' => 7341]);

        $this->assertStringNotContainsString('7341', str_replace([',', ' '], '', $this->textOfPdf((string) $this->papers(kind: PapersOfOrders::SLIPS, ids: [101])->getContent())));
    }

    public function test_nothing_ticked_or_nothing_there_prints_nothing(): void
    {
        $this->papers(kind: PapersOfOrders::LABELS, ids: [])->assertStatus(422);
        $this->papers(kind: PapersOfOrders::LABELS, ids: [999])->assertNotFound();
        $this->papers(kind: 'something-else', ids: [101])->assertStatus(422);
    }

    /** @param list<int> $ids */
    private function papers(string $kind, array $ids): TestResponse
    {
        return $this->getJson('/admin/orders/papers?' . http_build_query(['kind' => $kind, 'ids' => $ids]));
    }
}
