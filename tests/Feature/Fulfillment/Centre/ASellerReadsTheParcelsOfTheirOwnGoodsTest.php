<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\BusinessSetting;
use App\Models\ProviderFulfillment;
use App\Models\Seller;
use App\Services\Fulfillment\SellerParcels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\RestoresLanguageFiles;

/** A seller reads how the parcels of their goods stand, and nothing of the platform's own affairs or of another shop. */
class ASellerReadsTheParcelsOfTheirOwnGoodsTest extends FulfillmentTestCase
{
    use RestoresLanguageFiles;

    private const SELLER = 7;
    private const ANOTHER_SELLER = 8;
    private const ORDER = 100;

    private ProviderFulfillment $parcel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->parcel = $this->routeSingleProviderOrder(ProviderCode::M5azn, ['seller_is' => 'seller', 'seller_id' => self::SELLER]);
        DB::table('order_details')->where('order_id', self::ORDER)->update(['seller_id' => self::SELLER]);
        $this->parcel->update([
            'status' => FulfillmentStatus::InTransit, 'tracking_number' => 'TRK-1', 'tracking_url' => 'https://track.example.test/TRK-1', 'shipped_at' => now(),
            'provider_reference' => 'THEIR-77', 'provider_cost' => 91.37, 'last_error_message' => 'ERR_THEIRS',
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_nothing_is_shown_until_the_shop_turns_it_on(): void
    {
        $this->assertSame([], $this->read());
        $this->assertSame('', trim($this->page()));
    }

    public function test_a_parcel_is_told_with_its_state_its_tracking_and_its_goods(): void
    {
        $this->turnOn();

        [$parcel] = $this->read();

        $this->assertSame([1, 'in_transit', 'on', 'TRK-1'], [$parcel['number'], $parcel['state'], $parcel['stands'], $parcel['tracking_number']]);
        $this->assertSame([['order_detail_id' => $this->parcel->items->first()->order_detail_id, 'name' => 'Product 1', 'quantity' => 2]], $parcel['items']);
        $this->assertStringContainsString('TRK-1', $this->page());
    }

    public function test_neither_the_company_nor_a_cost_nor_a_reference_nor_its_own_error_is_told(): void
    {
        $this->turnOn();

        foreach ([json_encode($this->read(), JSON_UNESCAPED_SLASHES), $this->page()] as $told) {
            foreach (['m5azn', 'THEIR-77', '91.37', 'ERR_THEIRS', $this->parcel->reference, 'XSKU1', '1947201'] as $secret) {
                $this->assertStringNotContainsStringIgnoringCase($secret, $told);
            }
        }
    }

    public function test_another_seller_reads_nothing_and_neither_does_the_seller_whose_number_the_shop_itself_carries(): void
    {
        $this->turnOn();
        $this->assertSame([], $this->read(seller: self::ANOTHER_SELLER));

        DB::table('orders')->where('id', self::ORDER)->update(['seller_is' => 'admin']);
        $this->assertSame([], $this->read());
    }

    public function test_a_line_of_somebody_else_in_the_same_parcel_is_left_out(): void
    {
        $this->turnOn();
        $this->makeProduct(2);
        $theirs = $this->addLine(self::ORDER, 2, provider: ProviderCode::M5azn);
        DB::table('order_details')->where('id', $theirs)->update(['seller_id' => self::ANOTHER_SELLER]);
        DB::table('provider_fulfillment_items')->where('order_detail_id', $theirs)->update(['provider_fulfillment_id' => $this->parcel->id]);

        $this->assertSame(['Product 1'], array_column($this->read()[0]['items'], 'name'));
    }

    #[DataProvider('bookingsWithoutAnAnswer')]
    public function test_a_booking_without_an_answer_is_not_called_booked_and_shows_no_number(FulfillmentStatus $status): void
    {
        $this->turnOn();
        $this->parcel->update(['status' => $status]);

        [$parcel] = $this->read();

        $this->assertSame(['awaits_booking', null, null], [$parcel['state'], $parcel['tracking_number'], $parcel['tracking_url']]);
        $this->assertSame(translate('the_booking_is_not_confirmed_yet'), $parcel['state_label']);
    }

    public static function bookingsWithoutAnAnswer(): array
    {
        return [
            'it waits' => [FulfillmentStatus::Pending],
            'the answer was lost' => [FulfillmentStatus::ReconcilePending],
            'it is asked again later' => [FulfillmentStatus::RetryWait],
            'it was only tried' => [FulfillmentStatus::DryRun],
        ];
    }

    public function test_a_held_parcel_says_why(): void
    {
        $this->turnOn();
        $this->parcel->update(['status' => FulfillmentStatus::Held, 'hold_reason' => 'hold_route_unsupported']);

        $this->assertSame(translate('hold_route_unsupported'), $this->read()[0]['reason']);
        $this->assertStringContainsString(translate('hold_route_unsupported'), $this->page());
    }

    public function test_every_state_a_parcel_can_have_has_a_word(): void
    {
        $this->turnOn();

        foreach (FulfillmentStatus::cases() as $status) {
            $this->parcel->update(['status' => $status]);
            foreach ($this->read() as $parcel) {
                $this->assertDoesNotMatchRegularExpression('/_/', $parcel['state_label'], $status->value);
            }
        }
    }

    public function test_a_cancelled_parcel_is_no_parcel_any_more(): void
    {
        $this->turnOn();
        $this->parcel->update(['status' => FulfillmentStatus::Cancelled]);

        $this->assertSame([], $this->read());
    }

    /** @return list<array<string, mixed>> */
    private function read(int $seller = self::SELLER): array
    {
        return app(SellerParcels::class)->ofOrder(orderId: self::ORDER, sellerId: $seller);
    }

    private function page(): string
    {
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER]), 'seller');

        return view('vendor-views.order.partials.details._parcels', ['order' => ['id' => self::ORDER]])->render();
    }

    private function turnOn(): void
    {
        BusinessSetting::updateOrInsert(['type' => SellerParcels::SETTING], ['value' => '1']);
        Cache::flush();
    }
}
