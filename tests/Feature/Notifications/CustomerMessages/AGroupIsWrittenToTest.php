<?php

namespace Tests\Feature\Notifications\CustomerMessages;

use App\Models\Admin;
use App\Models\CustomerMessage;
use App\Models\CustomerSegment;
use App\Models\GroupMessage;
use App\Models\User;
use App\Services\Audience\Audiences;
use App\Services\CustomerMessages\GroupMessageResults;
use App\Services\CustomerMessages\GroupMessages;
use App\Services\CustomerMessages\MessageKind;
use App\Services\Marketing\MarketingConsent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What the administration writes to a group reaches those of the group who agreed, once, at its hour, and the newsletter goes the same way. */
class AGroupIsWrittenToTest extends CustomerMessagesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasTable('customer_segments')) {
            Schema::create('customer_segments', static function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('key');
                $table->text('rules')->nullable();
                $table->boolean('status')->default(true);
                $table->timestamps();
            });
        }
        if (!Schema::hasColumn('orders', 'currency_code')) {
            Schema::table('orders', static fn (Blueprint $table) => $table->string('currency_code')->nullable());
        }
        (require database_path('migrations/2027_06_01_100300_create_the_messages_to_a_group.php'))->up();
    }

    public function test_only_those_of_the_group_who_agreed_get_it_and_only_once(): void
    {
        $this->switchOn(MessageKind::Campaign);
        [$agreed, $silent, $another] = [$this->aCustomerWhoLivesIn('SA'), $this->aCustomerWhoLivesIn('SA'), $this->aCustomerWhoLivesIn('SA')];
        $this->agrees(customer: $agreed);
        $this->agrees(customer: $another);
        $this->boughtOnce($agreed, $silent);
        $message = $this->written(audience: $this->theGroupOfWhoBought());

        $this->assertSame(['people' => 2, 'agreed' => 1], app(Audiences::class)->preview(audience: $message->audience, market: 'SA', channels: $message->channels));

        app(GroupMessages::class)->schedule(message: $message, at: now()->addHour());
        $this->sendWhatIsWaiting();
        $this->assertSame([], $this->pushesTo($agreed), 'its hour has not come');

        $this->travel(61)->minutes();
        $this->sendWhatIsWaiting();
        $this->sendWhatIsWaiting();

        $this->assertCount(1, $this->pushesTo($agreed));
        $this->assertSame([], $this->pushesTo($silent));
        $this->assertSame([], $this->emailsTo($silent));
        $this->assertSame('no_yes', $this->outcomeOf(MessageKind::Campaign, $silent)['reason']);
        $this->assertDatabaseMissing('customer_messages', ['customer_id' => $another->id]);
        $this->assertSame(GroupMessage::LEFT, $message->refresh()->status);

        CustomerMessage::query()->where('customer_id', $agreed->id)->update(['opened_at' => now()]);
        $this->travel(1)->days();
        $this->boughtOnce($agreed);
        $result = app(GroupMessageResults::class)->of(ids: [$message->id])[$message->id];
        $this->assertSame(['people' => 2, 'sent' => 1, 'opened' => 1, 'waiting' => 0, 'bought' => 1, 'reasons' => ['no_yes' => 1]], $result);
    }

    public function test_nothing_leaves_while_the_switch_is_off_and_nobody_gets_it_after_it_was_stopped(): void
    {
        $customer = $this->aCustomerWhoLivesIn('SA');
        $this->agrees(customer: $customer);
        $message = $this->written(audience: Audiences::CUSTOMERS);

        app(GroupMessages::class)->schedule(message: $message, at: null);
        $this->sendWhatIsWaiting();
        $this->assertDatabaseCount('customer_messages', 0);

        $this->switchOn(MessageKind::Campaign);
        app(GroupMessages::class)->gatherThoseThatAreDue();
        app(GroupMessages::class)->stop(message: $message->refresh());
        $this->sendWhatIsWaiting();
        $this->assertSame([], $this->pushesTo($customer));
        $this->assertSame('stopped', $this->outcomeOf(MessageKind::Campaign, $customer)['reason']);
    }

    public function test_the_newsletter_reaches_the_list_of_its_shop_with_a_way_out_and_leaves_no_address_behind(): void
    {
        $this->switchOn(MessageKind::Campaign);
        $this->setMarketPolicy(market: 'SA', policy: MarketingConsent::POLICY_OPT_OUT);
        $this->signsUpForTheNewsletter(email: 'reader@example.test', shop: 'SA');
        $this->signsUpForTheNewsletter(email: 'neighbour@example.test', shop: 'AE');
        $message = $this->written(audience: Audiences::NEWSLETTER, channels: [MarketingConsent::CHANNEL_EMAIL]);

        app(GroupMessages::class)->schedule(message: $message, at: null);
        $this->sendWhatIsWaiting();

        $this->assertCount(1, $this->emailsTo('reader@example.test'));
        $this->assertSame([], $this->emailsTo('neighbour@example.test'));
        $this->assertNotNull($this->unsubscribeLinkIn((string) $this->emailsTo('reader@example.test')[0]->getHtmlBody()));
        $this->assertStringNotContainsString('reader@example.test', json_encode(DB::table('customer_messages')->get()));
    }

    public function test_a_test_goes_to_the_employee_who_wrote_it_and_to_nobody_else(): void
    {
        $customer = $this->aCustomerWhoLivesIn('SA');
        $this->agrees(customer: $customer);
        $message = $this->written(audience: Audiences::CUSTOMERS);
        $employee = (new Admin())->forceFill(['id' => 1, 'name' => 'Test', 'email' => 'employee@example.test', 'phone' => null]);

        $taken = app(GroupMessages::class)->tryOut(message: $message, employee: $employee);

        $this->assertSame([MarketingConsent::CHANNEL_PUSH => false, MarketingConsent::CHANNEL_EMAIL => true], $taken);
        $this->assertCount(1, $this->emailsTo('employee@example.test'));
        $this->assertSame([], $this->pushesTo($customer));
        $this->assertSame([], $this->emailsTo($customer));
        $this->assertDatabaseCount('customer_messages', 0);
    }

    /** @param list<string> $channels */
    private function written(string $audience, array $channels = [MarketingConsent::CHANNEL_PUSH, MarketingConsent::CHANNEL_EMAIL]): GroupMessage
    {
        return GroupMessage::query()->create(['title' => 'A heading', 'text' => 'Some words', 'audience' => $audience, 'market' => 'SA', 'channels' => $channels]);
    }

    private function theGroupOfWhoBought(): string
    {
        $segment = CustomerSegment::query()->forceCreate(['name' => 'Buyers', 'key' => 'buyers', 'status' => true, 'rules' => [['field' => 'orders_count', 'operator' => 'greater_than_or_equal', 'value' => 1]]]);

        return Audiences::ofSegment(segment: $segment);
    }

    private function boughtOnce(User ...$customers): void
    {
        foreach ($customers as $customer) {
            DB::table('orders')->insert(['customer_id' => $customer->id, 'is_guest' => 0, 'order_status' => 'delivered', 'order_amount' => 50, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
