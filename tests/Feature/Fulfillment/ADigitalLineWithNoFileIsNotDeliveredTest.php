<?php

namespace Tests\Feature\Fulfillment;

use App\Http\Controllers\Admin\Order\OrderController as AdminOrderController;
use App\Http\Controllers\Vendor\Order\OrderController as VendorOrderController;
use App\Models\Seller;
use App\Services\DeliveryManWalletService;
use App\Services\OrderStatusHistoryService;
use App\Services\Refund\RefundClaims;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\TestCase;

/**
 * An order holding a digital line whose file has not been uploaded is not marked delivered, whatever kind of request asks.
 *
 * Both panels hold the same gate before a move to `delivered`: a line whose `product_details` says `digital` and
 * `ready_after_sell` and whose `order_details.digital_file_after_sell` is still null refuses the move, because the customer has paid
 * for a download that does not exist yet. The admin panel's gate refuses whatever the caller asked for. The vendor panel's refusal
 * sat inside `if ($request->ajax())`, so a plain POST -- a form submit, a curl, anything that does not send `X-Requested-With` --
 * walked straight through it: the loop found the offending line, built no answer and carried on. The order then went to delivered
 * with everything that follows from it, the stock written down, the books settled by `DeliverySettlement` and the "your download is
 * ready" e-mail sent for a line with nothing to download.
 *
 * Whether a request carries that header is a presentation detail of the panel's own JavaScript; it is not a rule about digital
 * goods, and a vendor is authenticated either way. This is the same shape as the posted-address bypass of the website's checkout
 * gates (A2-07): a check that is real on one path and absent on another.
 */
class ADigitalLineWithNoFileIsNotDeliveredTest extends TestCase
{
    use BuildsReferralRewardWorld;

    private const ORDER = 300;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReferralRewardWorld();
        $this->migrateReferralRewardGrants();

        // The line the order holds has a product behind it, because the move the gate guards writes the shelf down before it settles
        // anything: `OrderRepository::updateStockOnOrderStatusChange()` loads `details.product` and decrements `current_stock`.
        if (!Schema::hasTable('products')) {
            Schema::create('products', function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->tinyInteger('status')->default(1);
                $table->integer('current_stock')->default(0);
                $table->text('variation')->nullable();
                $table->timestamps();
            });
        }

        // `Product`'s global `translate` scope always loads its translations and its reviews with itself.
        if (!Schema::hasTable('reviews')) {
            Schema::create('reviews', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->unsignedBigInteger('delivery_man_id')->nullable();
                $table->tinyInteger('status')->default(1);
                $table->integer('rating')->default(0);
            });
        }

        if (!Schema::hasTable('translations')) {
            Schema::create('translations', function (Blueprint $table) {
                $table->id();
                $table->string('translationable_type')->nullable();
                $table->unsignedBigInteger('translationable_id')->nullable();
                $table->string('locale')->nullable();
                $table->string('key')->nullable();
                $table->longText('value')->nullable();
            });
        }

        DB::table('products')->insert([
            'id' => 1,
            'name' => 'A guide the customer downloads',
            'status' => 1,
            'current_stock' => 5,
            'variation' => '[]',
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** A confirmed order of this vendor with one digital line that is waiting for its file. */
    private function orderAwaitingItsDigitalFile(?string $file = null, string $sellerIs = 'seller'): void
    {
        $this->makeOrder(id: self::ORDER, attributes: [
            'order_status' => 'confirmed',
            'seller_id' => $sellerIs === 'seller' ? self::SELLER_ID : null,
            'seller_is' => $sellerIs,
        ]);
        DB::table('order_details')->insert([
            'order_id' => self::ORDER,
            'product_id' => 1,
            'seller_id' => $sellerIs === 'seller' ? self::SELLER_ID : null,
            'product_details' => json_encode(['product_type' => 'digital', 'digital_product_type' => 'ready_after_sell']),
            'digital_file_after_sell' => $file,
            'delivery_status' => 'pending',
            'payment_status' => 'paid',
            'qty' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function askTheVendorPanelToDeliver(bool $asJson): mixed
    {
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER_ID, 'f_name' => 'Vendor']), 'seller');
        $request = Request::create('/vendor/orders/status', 'POST', ['id' => self::ORDER, 'order_status' => 'delivered']);

        if ($asJson) {
            $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        }

        return app(VendorOrderController::class)->updateStatus(
            $request,
            app(DeliveryManWalletService::class),
            app(OrderStatusHistoryService::class),
            app(RefundClaims::class),
        );
    }

    private function askTheAdminPanelToDeliver(): mixed
    {
        $request = Request::create('/admin/orders/status', 'POST', ['id' => self::ORDER, 'order_status' => 'delivered']);

        return app(AdminOrderController::class)->updateStatus(
            $request,
            app(DeliveryManWalletService::class),
            app(OrderStatusHistoryService::class),
            app(RefundClaims::class),
        );
    }

    private function statusNow(): string
    {
        return (string) DB::table('orders')->where('id', self::ORDER)->value('order_status');
    }

    public function test_a_plain_post_to_the_vendor_panel_does_not_deliver_an_order_whose_digital_file_is_missing(): void
    {
        $this->orderAwaitingItsDigitalFile();

        $response = $this->askTheVendorPanelToDeliver(asJson: false);

        $this->assertSame(0, $response->getData(true)['status']);
        $this->assertSame('confirmed', $this->statusNow(), 'the order stays where it was');
    }

    public function test_a_json_request_to_the_vendor_panel_is_refused_as_it_always_was(): void
    {
        $this->orderAwaitingItsDigitalFile();

        $response = $this->askTheVendorPanelToDeliver(asJson: true);

        $this->assertSame(0, $response->getData(true)['status']);
        $this->assertSame('confirmed', $this->statusNow());
    }

    public function test_the_admin_panel_refuses_the_same_order_on_a_plain_post(): void
    {
        $this->orderAwaitingItsDigitalFile(sellerIs: 'admin');

        $response = $this->askTheAdminPanelToDeliver();

        $this->assertSame(0, $response->getData(true)['status']);
        $this->assertSame('confirmed', $this->statusNow(), 'which is the reading the vendor panel now shares');
    }

    public function test_the_file_being_there_lets_the_order_through(): void
    {
        $this->orderAwaitingItsDigitalFile(file: 'the-file-the-customer-paid-for.pdf');
        DB::table('order_transactions')->insert(['order_id' => self::ORDER, 'status' => 'disburse']);

        $this->askTheVendorPanelToDeliver(asJson: false);

        $this->assertSame('delivered', $this->statusNow(), 'so the refusal is about the missing file and not about the request');
    }

    /** Neither panel's status screen may make a refusal depend on the caller asking for JSON. */
    public function test_neither_status_screen_conditions_its_refusals_on_the_caller_asking_for_json(): void
    {
        foreach ([
            'app/Http/Controllers/Vendor/Order/OrderController.php',
            'app/Http/Controllers/Admin/Order/OrderController.php',
        ] as $file) {
            $this->assertStringNotContainsString(
                'ajax()',
                $this->sourceOfUpdateStatus(file: base_path($file)),
                $file . '::updateStatus decides something by the kind of request rather than by the order',
            );
        }
    }

    /** The body of `updateStatus`, with its comments taken out, since a comment may name what the code may not decide by. */
    private function sourceOfUpdateStatus(string $file): string
    {
        $source = file_get_contents($file);
        $at = strpos($source, 'function updateStatus');
        $this->assertNotFalse($at, $file . ' has no updateStatus');
        $open = strpos($source, '{', $at);
        $depth = 0;

        for ($position = $open, $length = strlen($source); $position < $length; $position++) {
            if ($source[$position] === '{') {
                $depth++;
            } elseif ($source[$position] === '}') {
                $depth--;

                if ($depth === 0) {
                    break;
                }
            }
        }

        return $this->withoutComments(php: substr($source, $open, $position - $open + 1));
    }

    private function withoutComments(string $php): string
    {
        $code = '';

        foreach (token_get_all('<?php ' . $php) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }
}
