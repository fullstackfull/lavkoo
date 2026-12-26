<?php

namespace Tests\Feature\Customer;

use App\Http\Controllers\Web\ChattingController;
use App\Http\Requests\Web\ChattingRequest;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\BuildsSellerApiWorld;
use Tests\TestCase;

/**
 * A customer's messages open on the newest conversation, and a conversation is kept under the seller's number.
 *
 * The page asked for it with the number of the seller's shop. The two are equal only where shops were created in step with sellers; the
 * shop of the platform itself takes a number of its own, so on a new installation they never are. The page then said that there was no
 * conversation, and marked as read whatever another seller had written under that number.
 */
class TheFirstConversationIsTheOneOfTheSellerItNamesTest extends TestCase
{
    use BuildsSellerApiWorld;

    private const CUSTOMER = 5;

    private const SHOP_OF_THE_SELLER = 2;

    private const SELLER_WITH_THE_NUMBER_OF_THAT_SHOP = 2;

    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        config(['view.paths' => [resource_path('themes/default'), resource_path('views')]]);
        app('view')->getFinder()->setPaths(config('view.paths'));
        $this->buildSellerApiWorld();
        $this->createSellerApiTable('shops', function (Blueprint $table): void {
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('name')->nullable();
            $table->string('contact')->nullable();
            $table->string('image')->nullable();
            $table->boolean('temporary_close')->default(0);
            $table->timestamps();
        });
        $this->createSellerApiTable('storages', function (Blueprint $table): void {
            $table->string('data_id');
            $table->string('data_type');
            $table->string('key')->nullable();
            $table->string('value');
            $table->timestamps();
        });
        $this->createSellerApiTable('chattings', function (Blueprint $table): void {
            foreach (['user_id', 'seller_id', 'delivery_man_id', 'admin_id', 'shop_id'] as $column) {
                $table->unsignedBigInteger($column)->nullable();
            }
            $table->text('message')->nullable();
            $table->json('attachment')->nullable();
            $table->boolean('sent_by_customer')->default(0);
            $table->boolean('sent_by_seller')->default(0);
            $table->boolean('seen_by_customer')->default(0);
            $table->timestamps();
        });
        DB::table('shops')->insert([
            ['id' => 1, 'seller_id' => 0, 'name' => 'The platform'],
            ['id' => self::SHOP_OF_THE_SELLER, 'seller_id' => self::SELLER, 'name' => 'Shop'],
            ['id' => 3, 'seller_id' => self::SELLER_WITH_THE_NUMBER_OF_THAT_SHOP, 'name' => 'Other shop'],
        ]);
        $this->be((new User())->forceFill(['id' => self::CUSTOMER]), 'customer');
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerApiWorld();
        parent::tearDown();
    }

    public function test_the_page_opens_on_what_was_said_with_the_newest_seller(): void
    {
        $this->aLineOf(seller: self::SELLER_WITH_THE_NUMBER_OF_THAT_SHOP, shop: 3, message: 'From the other shop');
        $this->aLineOf(seller: self::SELLER, shop: self::SHOP_OF_THE_SELLER, message: 'From the shop');

        $page = $this->theMessages();

        $this->assertSame('Shop', $page['lastChatUser']->name);
        $this->assertSame(['From the shop'], collect($page['chattingMessages'])->pluck('message')->all());
    }

    public function test_only_the_conversation_that_is_opened_counts_as_read(): void
    {
        $this->aLineOf(seller: self::SELLER_WITH_THE_NUMBER_OF_THAT_SHOP, shop: 3, message: 'From the other shop');
        $this->aLineOf(seller: self::SELLER, shop: self::SHOP_OF_THE_SELLER, message: 'From the shop');

        $page = $this->theMessages();

        $this->assertSame([self::SELLER], DB::table('chattings')->where('seen_by_customer', 1)->pluck('seller_id')->all());
        $this->assertSame([0, 1], collect($page['allChattingUsers'])->pluck('unseen_message_count')->values()->all());
    }

    #[TestWith(['vendor_id'])]
    #[TestWith(['delivery_man_id'])]
    public function test_a_message_to_nobody_is_refused_and_not_kept(string $to): void
    {
        foreach (['delivery_men', 'users'] as $people) {
            if (!Schema::hasTable($people)) {
                Schema::create($people, static fn (Blueprint $table) => $table->id());
            }
        }

        try {
            app(ChattingController::class)->addMessage(request: ChattingRequest::create('/message', 'POST', [$to => 9999, 'message' => 'Hello']));
            $this->fail('the message was accepted');
        } catch (NotFoundHttpException) {
            $this->assertSame(0, DB::table('chattings')->count());
        }
    }

    private function theMessages(): array
    {
        return app(ChattingController::class)->index(request: Request::create('/chat/vendor'), type: 'vendor')->getData();
    }

    private function aLineOf(int $seller, int $shop, string $message): void
    {
        DB::table('chattings')->insert([
            'user_id' => self::CUSTOMER, 'seller_id' => $seller, 'shop_id' => $shop, 'message' => $message,
            'sent_by_seller' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
