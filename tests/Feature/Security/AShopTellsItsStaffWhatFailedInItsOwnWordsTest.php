<?php

namespace Tests\Feature\Security;

use App\Enums\SalesChannels\SalesChannel;
use App\Http\Controllers\Admin\SalesChannels\ChannelAccountOperationsController;
use App\Http\Controllers\Admin\Settings\StorageConnectionSettingsController;
use App\Http\Controllers\Admin\ZenderSettingController;
use App\Http\Requests\Admin\S3CredentialAddOrUpdateRequest;
use App\Models\SalesChannelAccount;
use App\Models\ZenderSetting;
use App\Services\MailService;
use App\Services\SalesChannels\Trendyol\TrendyolWebhookManager;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;
use Throwable;

/**
 * Somebody of the staff who tests a connection is told which of a few things went wrong: the host was not reached, the sign-in was refused, or something
 * else. The text of the failure, which names hosts and statements, is reported.
 */
class AShopTellsItsStaffWhatFailedInItsOwnWordsTest extends TestCase
{
    private const HOST = 'mail.inside.example';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('zender_settings', static function (Blueprint $table): void {
            $table->id();
            foreach (['base_url', 'secret', 'type', 'message', 'account', 'mode', 'device', 'gateway'] as $text) {
                $table->text($text)->nullable();
            }
            foreach (['enabled', 'expire', 'priority', 'sim'] as $number) {
                $table->integer($number)->nullable();
            }
            $table->timestamps();
        });
        DB::table('business_settings')->insert(['type' => 'mail_config', 'value' => json_encode(['status' => 1])]);
        Exceptions::fake();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('zender_settings');
        Schema::dropIfExists('business_settings');

        parent::tearDown();
    }

    /** @return array<string, array{Throwable, string}> */
    public static function mailsThatWereNotSent(): array
    {
        return [
            'the host was not reached' => [new TransportException('Connection could not be established with host "' . self::HOST . ':587"'), 'connection_status_failed'],
            'the sign-in was refused' => [new TransportException('Failed to authenticate on SMTP server ' . self::HOST, 535), 'wrong_credential'],
            'the host refused the mail' => [new TransportException('Expected response code "250" but got code "550" from ' . self::HOST, 550), 'something_went_wrong'],
            'anything else' => [new Exception('a view named ' . self::HOST), 'something_went_wrong'],
        ];
    }

    #[DataProvider('mailsThatWereNotSent')]
    public function test_a_test_mail_says_why_it_was_not_sent(Throwable $failure, string $reason): void
    {
        Mail::shouldReceive('to->send')->andThrow($failure);

        $this->assertSame(['status' => 2, 'message' => translate($reason)], app(MailService::class)->sendMail(new Request(['email' => 'staff@example.test'])));
        Exceptions::assertReported($failure::class);
    }

    /** @return array<string, array{string, Throwable, string}> */
    public static function messagesThatWereNotSent(): array
    {
        $unreached = new ConnectionException('cURL error 6: Could not resolve host: ' . self::HOST);
        $other = new Exception('a statement of ' . self::HOST);

        return [
            'a text to a host that was not reached' => ['sms', $unreached, 'connection_status_failed'],
            'a text' => ['sms', $other, 'something_went_wrong'],
            'a WhatsApp message to a host that was not reached' => ['whatsapp', $unreached, 'connection_status_failed'],
            'a WhatsApp message' => ['whatsapp', $other, 'something_went_wrong'],
        ];
    }

    #[DataProvider('messagesThatWereNotSent')]
    public function test_a_test_message_says_why_it_was_not_sent(string $type, Throwable $failure, string $reason): void
    {
        ZenderSetting::query()->create([
            'enabled' => 1, 'base_url' => 'https://' . self::HOST, 'secret' => 'secret', 'type' => $type, 'message' => '{{otp}}', 'account' => 'account',
            'mode' => 'devices', 'device' => 'device',
        ]);
        Http::fake(static fn () => throw $failure);

        $answer = app(ZenderSettingController::class)->test(new Request(['phone' => '+966500000000']));

        $this->assertSame(500, $answer->getStatusCode());
        $this->assertSame(translate($reason), $answer->getData(true)['error']);
        $this->assertStringNotContainsString(self::HOST, $answer->getContent());
        Exceptions::assertReported($failure::class);
    }

    public function test_a_storage_that_was_not_reached_is_said_to_be_that_and_not_a_wrong_key(): void
    {
        $answer = app(StorageConnectionSettingsController::class)->updateS3Credential(new S3CredentialAddOrUpdateRequest([
            's3_key' => 'key', 's3_secret' => 'secret', 's3_region' => 'us-east-1', 's3_bucket' => 'bucket', 's3_url' => 'http://127.0.0.1:1', 's3_endpoint' => 'http://127.0.0.1:1',
        ]));

        $this->assertSame(['status' => 0, 'error' => translate('connection_status_failed') . '.'], $answer->getData(true));
        Exceptions::assertReportedCount(1);
    }

    /** The refusals of a sales channel are shown as they were written. A failed query is of the same family of exceptions, and is not one of them. */
    public function test_a_failed_query_is_not_shown_as_a_refusal_of_a_sales_channel(): void
    {
        $this->mock(TrendyolWebhookManager::class)->shouldReceive('list')->andReturnUsing(static fn () => DB::table('sales_channel_accounts')->get());
        $account = (new SalesChannelAccount())->forceFill(['id' => 1, 'channel' => SalesChannel::Trendyol->value]);

        $this->expectException(QueryException::class);
        app(ChannelAccountOperationsController::class)->listWebhooks($account);
    }
}
