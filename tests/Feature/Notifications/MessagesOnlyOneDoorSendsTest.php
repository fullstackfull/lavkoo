<?php

namespace Tests\Feature\Notifications;

use App\Models\Admin;
use App\Models\ZenderSetting;
use Illuminate\Http\Client\Request as OutgoingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** The messages that a single screen or address sends without an event: each is asked for where a person asks for it, and read as it left. */
class MessagesOnlyOneDoorSendsTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        // Whole, not by its default alone: on MySQL the rows of the shop before this one are still there when the application starts, and its mail account is set over the file's.
        config(['mail' => ['default' => 'array', 'mailers' => ['array' => ['transport' => 'array']], 'from' => ['address' => 'shop@example.test', 'name' => 'Test shop']]]);
        Mail::purge();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_points_turned_into_money_are_confirmed_to_their_owner_with_the_amount(): void
    {
        $this->set(['wallet_status' => '1', 'loyalty_point_status' => '1', 'loyalty_point_minimum_point' => '10', 'loyalty_point_exchange_rate' => '100']);
        DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->update(['loyalty_point' => 1000, 'email' => 'owner@example.test', 'f_name' => 'Mona', 'l_name' => 'Ali']);
        $this->signIn();

        $this->postJson('api/v1/customer/loyalty/loyalty-exchange-currency', ['point' => 200])->assertOk();

        $written = DB::table('wallet_transactions')->where('user_id', WholeShop::CUSTOMER_ID)->latest('id')->first();
        $letter = $this->letters()->sole();
        $this->assertSame('owner@example.test', $letter->getTo()[0]->getAddress());
        $this->assertSame(translate('Add_Fund_To_Wallet'), $letter->getSubject());
        $this->assertStringContainsString('Mona Ali', $letter->getHtmlBody());
        $this->assertStringContainsString($written->transaction_id, $letter->getHtmlBody());
        $this->assertStringContainsString(webCurrencyConverter($written->credit), $letter->getHtmlBody());
    }

    public function test_the_answer_of_the_platform_reaches_who_wrote_to_it_and_is_kept_beside_their_message(): void
    {
        $this->set(['mail_config' => ['status' => 1]]);
        $id = DB::table('contacts')->insertGetId(['name' => 'Omar', 'email' => 'omar@example.test', 'mobile_number' => '0500000000', 'subject' => 'Where', 'message' => 'Where is it?', 'seen' => 0]);
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1]), 'admin');

        $this->withoutMiddleware()->post(route('admin.contact.send-mail', ['id' => $id]), ['subject' => 'Your question', 'mail_body' => "It left today.\n<b>Thank you</b>"])->assertRedirect();

        $letter = $this->letters()->sole();
        $this->assertSame(['omar@example.test', 'Your question'], [$letter->getTo()[0]->getAddress(), $letter->getSubject()]);
        $this->assertStringContainsString('It left today.', $letter->getHtmlBody());
        $this->assertStringNotContainsString('<b>Thank you</b>', $letter->getHtmlBody());
        $kept = json_decode(DB::table('contacts')->where('id', $id)->value('reply'), true);
        $this->assertNotEmpty($kept['at'], 'the answer says when it left');
        $this->assertEquals(['subject' => 'Your question', 'body' => "It left today.\n<b>Thank you</b>", 'before' => []], array_diff_key($kept, ['at' => true]), 'MySQL keeps the keys of a JSON column in its own order');
    }

    public function test_the_code_of_a_new_password_is_written_on_whatsapp_where_the_operator_chose_it(): void
    {
        DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->update(['phone' => '+966500000007']);
        ZenderSetting::query()->delete();
        ZenderSetting::create(['enabled' => true, 'type' => 'whatsapp', 'base_url' => 'https://messages.example.test/', 'secret' => 'made-up', 'account' => 'shop-account', 'message' => 'Your code is {{otp}}.', 'priority' => 1]);
        Http::fake(['messages.example.test/*' => Http::response(['status' => 200])]);

        $this->postJson('api/v1/auth/forgot-password', ['email_or_phone' => '+966500000007', 'type' => 'phone'])->assertOk()->assertJsonPath('message', translate('OTP_sent_successfully'));

        $code = DB::table('password_resets')->where('identity', '+966500000007')->value('token');
        $this->assertNotEmpty($code);
        Http::assertSentCount(1);
        Http::assertSent(function (OutgoingRequest $request) use ($code): bool {
            $sent = collect($request->data())->pluck('contents', 'name');

            return $request->url() === 'https://messages.example.test/api/send/whatsapp'
                && $sent['recipient'] === '+966500000007' && $sent['account'] === 'shop-account' && $sent['message'] === "Your code is {$code}.";
        });
    }

    /** @param array<string, string|array<string, mixed>> $settings */
    private function set(array $settings): void
    {
        foreach ($settings as $type => $value) {
            DB::table('business_settings')->where('type', $type)->delete();
            DB::table('business_settings')->insert(['type' => $type, 'value' => is_array($value) ? json_encode($value) : $value]);
        }
        cache()->flush();
    }

    private function letters(): Collection
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->map(static fn ($sent) => $sent->getOriginalMessage())->values();
    }
}
