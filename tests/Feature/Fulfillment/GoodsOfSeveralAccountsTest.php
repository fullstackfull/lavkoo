<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\OperationMode;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderCatalogItem;
use App\Models\ProviderFulfillment;
use App\Models\ProviderProductMapping;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\FulfillmentRouter;
use App\Services\Fulfillment\OrderItemOwnershipSnapshotter;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Payments\PaymentMethodsOnTheRoute;
use App\Services\Shipping\ShippingEligibility;
use App\Services\Shipping\ShippingRefusal;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\Fulfillment\ProvesCash;

/** One order with goods of several accounts of a supplier, and of several of its services: who goes with whom, for what cash, and over which road. */
class GoodsOfSeveralAccountsTest extends M5aznAccountsTestCase
{
    use ProvesCash;

    private const ORDER = 700;

    private int $products = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['fulfillment.cod.allow_mixed' => false]);
    }

    public function test_goods_from_abroad_leave_in_a_parcel_of_their_own_and_the_two_are_worth_the_order(): void
    {
        $account = $this->account('first');
        $this->order();
        $this->line($account, 'local', 60);
        $this->line($account, 'ali_express', 30);
        $this->line($account, 'local', 10);

        $this->assertCount(2, app(FulfillmentRouter::class)->route(self::ORDER));

        $parcels = $this->parcels();
        $this->assertSame([[60.0, 10.0], [30.0]], $parcels->map(static fn (ProviderFulfillment $parcel): array => $parcel->items->pluck('line_total')->map(floatval(...))->all())->all());
        $this->assertSame([$account->id, $account->id], $parcels->map(static fn (ProviderFulfillment $parcel): int => (int) $parcel->fulfillment_account_id)->all());
        $this->assertSame([70.0, 30.0], $parcels->map(static fn (ProviderFulfillment $parcel): float => (float) $parcel->total_amount)->all());
        $this->assertSame([], app(FulfillmentRouter::class)->route(self::ORDER), 'routing again makes nothing twice');
    }

    public function test_two_accounts_never_share_a_parcel_and_share_cash_only_where_both_may(): void
    {
        [$first, $second] = [$this->account('first'), $this->account('second')];
        $this->order(cash: true);
        $this->line($first, 'local', 75);
        $this->line($second, 'local', 25);
        app(FulfillmentRouter::class)->route(self::ORDER);

        $this->assertSame([$first->id, $second->id], $this->parcels()->map(static fn (ProviderFulfillment $parcel): int => (int) $parcel->fulfillment_account_id)->all());
        $this->assertSame([HoldReason::MIXED_COD_BLOCKED, HoldReason::MIXED_COD_BLOCKED], $this->parcels()->pluck('hold_reason')->all());

        config(['fulfillment.cod.allow_mixed' => true]);
        $this->provesCash('m5azn', $first->id);
        $this->assertFalse(app(FulfillmentRouter::class)->reevaluateHold($this->parcels()[0]->id), 'one of the two is not enough');

        $this->provesCash('m5azn', $second->id);
        foreach ($this->parcels() as $parcel) {
            $this->assertTrue(app(FulfillmentRouter::class)->reevaluateHold($parcel->id));
        }
        $this->assertSame([75.0, 25.0], $this->parcels()->map(static fn (ProviderFulfillment $parcel): float => (float) $parcel->cod_amount)->all());
    }

    public function test_cash_is_not_offered_for_goods_from_abroad(): void
    {
        config(['gcc.payments.route_methods.enabled' => true]);
        $account = $this->account('first');
        $this->mayDo()->writeRoad($this->named($account), 'SA', 'SA', ['cash_terms_say' => true, 'cash_is_proved' => true, 'cash_proof' => 'made-up contract']);
        $this->mayDo()->chooseCash($this->named($account), 'SA', 'SA', isOpen: true);
        $this->provesCash('m5azn', $account->id);
        $this->order(cash: true);
        $this->line($account, 'local', 50);
        $ask = static fn (): ?string => app(PaymentMethodsOnTheRoute::class)->refusalForOrder(self::ORDER, 'cash_on_delivery');
        $this->assertNull($ask());

        $this->line($account, 'ali_express', 50);

        $this->assertSame(PaymentMethodsOnTheRoute::COURIER_CANNOT_COLLECT_CASH, $ask());
    }

    public function test_a_road_of_a_further_account_is_open_by_its_own_row_alone_from_the_order_to_the_queue(): void
    {
        config(['gcc.shipping.cross_border.enabled' => true]);
        $account = $this->account('first', opensItsRoad: false);
        $this->allow($account, CarrierOperation::OrderPreparing, OperationMode::ByItself);
        $this->order();
        $this->line($account, 'local', 100);
        app(FulfillmentRouter::class)->route(self::ORDER);
        $parcel = $this->parcels()->sole();
        Http::fake(['https://m5azn.com/api/v1/auth/login' => $this->loginResponse(), 'https://m5azn.com/api/v1/orders' => Http::response(['data' => ['id' => 77]])]);

        $this->assertSame([ShippingRefusal::NO_CARRIER_SERVES_THIS_ROUTE], app(ShippingEligibility::class)->decideForOrder(self::ORDER)->reasons);
        app(ProviderOrderDispatcher::class)->dispatch($parcel->id, manual: true);
        $this->assertSame([FulfillmentStatus::Held, HoldReason::ROUTE_UNSUPPORTED], [$parcel->refresh()->status, $parcel->hold_reason]);
        Http::assertNothingSent();

        $this->openRoad($account);
        $this->assertTrue(app(ShippingEligibility::class)->decideForOrder(self::ORDER)->allowed);
        $parcel->forceFill(['status' => FulfillmentStatus::Pending, 'hold_reason' => null])->save();
        $this->assertNotSame(ProviderOrderDispatcher::SKIPPED, app(ProviderOrderDispatcher::class)->dispatch($parcel->id, manual: true));
        Http::assertSent(static fn (Request $request): bool => str_ends_with($request->url(), '/orders'));
    }

    public function test_the_account_that_stood_before_goes_where_it_went_until_its_road_is_closed(): void
    {
        config(['gcc.shipping.cross_border.enabled' => true]);
        $this->account('first', opensItsRoad: false);
        $this->makeProduct(1, ProviderCode::M5azn, ['storefront_country' => 'SA']);
        $this->order();
        $this->addLine(self::ORDER, 1, 1, 100, ProviderCode::M5azn);
        $this->assertTrue(app(ShippingEligibility::class)->decideForOrder(self::ORDER)->allowed);

        $standing = new AccountOfACompany(provider: 'm5azn', id: $this->configOf('')->accountId ?? 0);
        $this->mayDo()->chooseRoad($standing, 'SA', 'SA', isOpen: false);

        $this->assertSame([ShippingRefusal::NO_CARRIER_SERVES_THIS_ROUTE], app(ShippingEligibility::class)->decideForOrder(self::ORDER)->reasons);
    }

    private function account(string $name, bool $opensItsRoad = true): ProviderAccount
    {
        $account = $this->openFurther('SA', $name, 'SAR', 'SA', ['dispatch_enabled' => true, 'auto_dispatch' => true, 'dry_run' => false]);
        if ($opensItsRoad) {
            $this->openRoad($account);
        }

        return $account;
    }

    private function openRoad(ProviderAccount $account): void
    {
        $this->mayDo()->writeRoad($this->named($account), 'SA', 'SA', ['terms_say' => true, 'is_proved' => true, 'proof' => 'made-up contract']);
        $this->mayDo()->chooseRoad($this->named($account), 'SA', 'SA', isOpen: true);
    }

    private function mayDo(): WhatAnAccountMayDo
    {
        return app(WhatAnAccountMayDo::class);
    }

    private function named(ProviderAccount $account): AccountOfACompany
    {
        return new AccountOfACompany(provider: 'm5azn', id: $account->id);
    }

    private function order(bool $cash = false): void
    {
        $this->makeOrder(self::ORDER, $cash ? ['payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid'] : []);
    }

    private function line(ProviderAccount $account, string $supply, float $amount): void
    {
        $product = $this->makeProduct(++$this->products, ProviderCode::M5azn, ['storefront_country' => 'SA']);
        $owner = ['provider' => 'm5azn', 'country' => $account->country, 'account_id' => $account->id, 'external_id' => 'E' . $product];
        ProviderProductMapping::create($owner + ['product_id' => $product, 'variant_key' => '', 'external_variant_id' => '', 'external_sku' => 'S' . $product, 'status' => MappingStatus::Approved, 'stock_source' => 'manual']);
        ProviderCatalogItem::create($owner + ['source' => 'api', 'payload' => [], 'payload_hash' => 'x', 'status' => 'new', 'product_type' => $supply, 'first_seen_at' => now(), 'last_seen_at' => now()]);
        app(OrderItemOwnershipSnapshotter::class)->capture(
            orderId: self::ORDER, orderDetailId: $this->addLine(self::ORDER, $product, 1, $amount), product: (array) DB::table('products')->find($product),
            variant: null, quantity: 1, unitPrice: $amount, netAmount: $amount, lineTax: 0, taxModel: 'include',
        );
    }

    /** @return Collection<int, ProviderFulfillment> */
    private function parcels(): Collection
    {
        return ProviderFulfillment::with('items')->where('order_id', self::ORDER)->orderBy('id')->get()->toBase();
    }
}
