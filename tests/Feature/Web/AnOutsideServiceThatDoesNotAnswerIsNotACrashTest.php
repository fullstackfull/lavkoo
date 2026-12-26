<?php

namespace Tests\Feature\Web;

use App\Services\FirebaseService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A map, a one-time code or a captcha is asked of somebody else, and sometimes nobody answers. Eight places ask without an answer of their own
 * for that, and the customer or the courier met the error page of a crash.
 */
class AnOutsideServiceThatDoesNotAnswerIsNotACrashTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCoreSchema();
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out for https://identitytoolkit.googleapis.com/v1/accounts?key=a-key'));
        Route::any('api/v1/outside-service-of-the-test', fn () => app(FirebaseService::class)->sendOtp('+96550000001'));
        Route::any('outside-service-of-the-test', fn () => app(FirebaseService::class)->sendOtp('+96550000001'))->middleware([StartSession::class]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_an_app_reads_that_the_service_is_not_available(): void
    {
        $answer = $this->get('api/v1/outside-service-of-the-test')->assertStatus(503)->assertJsonPath('errors.0.code', 'service_unavailable');

        $this->assertStringNotContainsString('a-key', $answer->getContent());
    }

    public function test_a_form_goes_back_to_where_it_was_sent_from(): void
    {
        $this->from('/sign-in')->post('outside-service-of-the-test')->assertRedirect('/sign-in');
        $this->postJson('outside-service-of-the-test')->assertStatus(503);
    }
}
