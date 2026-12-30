<?php

namespace Tests\Feature\Security;

use App\Services\Identity\WhoAProviderVouchesFor;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsRestCustomerAuthSchema;
use Tests\Support\LoadsPassportKeys;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** What the shop takes from Google and Facebook when its app signs somebody in: a token made for the shop's own app, about the person who is named (SEC-03). */
final class AProviderVouchesForThisShopsAppTest extends TestCase
{
    use BuildsRestCustomerAuthSchema;
    use LoadsPassportKeys;
    use RestoresLanguageFiles;

    private const DOORS = ['the address of the app' => '/api/v1/auth/social-customer-login', 'the address of older apps' => '/api/v1/auth/social-login'];

    /** @var list<array<string, mixed>> */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberLanguageFiles();
        $this->loadPassportKeys();
        $this->buildRestCustomerAuthSchema();
        $this->withoutMiddleware(ThrottleRequests::class);
        DB::table('users')->insert(['id' => 5, 'name' => 'Layla', 'f_name' => 'Layla', 'l_name' => 'A', 'email' => 'layla@example.test', 'phone' => '0500000005', 'password' => bcrypt('x'), 'is_active' => 1, 'is_phone_verified' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        $this->removePassportKeys();
        $this->restoreLanguageFiles();
        parent::tearDown();
    }

    /** @return array<string, array{string, string, array<string, mixed>, bool}> */
    public static function tokens(): array
    {
        $cases = [];
        foreach (self::DOORS as $door => $address) {
            foreach ([
                'google, for the app' => ['google', ['aud' => 'our-app', 'azp' => 'our-app'], true],
                'google, for the website' => ['google', ['aud' => 'our-website'], true],
                'google, for another app' => ['google', ['aud' => 'another-app', 'azp' => 'another-app'], false],
                'google, for another app, asked for by ours' => ['google', ['aud' => 'another-app', 'azp' => 'our-app'], false],
                'google, for nobody named' => ['google', [], false],
                'facebook, for the app' => ['facebook', ['id' => 'our-app'], true],
                'facebook, for another app' => ['facebook', ['id' => 'another-app'], false],
            ] as $what => [$medium, $madeFor, $isTaken]) {
                $cases["$door: $what"] = [$address, $medium, $madeFor, $isTaken];
            }
        }

        return $cases;
    }

    /** @param array<string, mixed> $madeFor */
    #[DataProvider('tokens')]
    public function test_a_shop_that_named_its_apps_takes_only_a_token_made_for_them(string $address, string $medium, array $madeFor, bool $isTaken): void
    {
        $this->theShopSays(appClients: "our-app\nour-app-on-iphone");

        $answer = $this->signsIn(address: $address, medium: $medium, answers: [$madeFor, $this->laylaAt($medium)]);

        $this->assertSame($isTaken, is_string($answer->json('token')), (string) $answer->getContent());
        $this->assertSame($isTaken ? 1 : 0, DB::table('oauth_access_tokens')->count());
    }

    #[DataProvider('houses')]
    public function test_a_shop_that_has_not_named_them_yet_signs_its_customers_in_as_before(string $medium): void
    {
        $this->theShopSays(appClients: null);

        $this->signsIn(address: self::DOORS['the address of the app'], medium: $medium, answers: [$this->laylaAt($medium)])->assertOk()->assertJson(['status' => true]);
        $this->assertSame(['google', 'facebook'], WhoAProviderVouchesFor::housesThatDoNotAskForWhom());
    }

    /** @return array<string, array{string}> */
    public static function houses(): array
    {
        return ['google' => ['google'], 'facebook' => ['facebook']];
    }

    public function test_the_person_the_token_is_about_is_the_person_who_is_signed_in(): void
    {
        foreach (self::DOORS as $address) {
            $this->assertNull($this->signsIn(address: $address, medium: 'facebook', answers: [['id' => 'somebody-else', 'name' => 'S', 'email' => 'layla@example.test']])->json('token'));
            $this->assertNull($this->signsIn(address: $address, medium: 'google', answers: [['email_verified' => false] + $this->laylaAt('google')])->json('token'));
            $this->assertNull($this->signsIn(address: $address, medium: 'google', answers: [['email' => 'another@example.test'] + $this->laylaAt('google')])->json('token'));
        }
        $this->assertSame(0, DB::table('oauth_access_tokens')->count());
    }

    /** What the app sends goes into the question as a value and never as a part of the address. */
    public function test_what_the_app_sends_does_not_change_the_question(): void
    {
        foreach (self::DOORS as $address) {
            $this->asked = [];
            $this->signsIn(address: $address, medium: 'facebook', answers: [$this->laylaAt('facebook')], token: 'token&fields=other', uniqueId: 'me/friends?x=');

            parse_str($this->asked[0]['request']->getUri()->getQuery(), $query);
            $this->assertSame(['/me', 'token&fields=other', 'id,name,email'], [$this->asked[0]['request']->getUri()->getPath(), $query['access_token'], $query['fields']]);
        }
    }

    public function test_a_list_in_the_place_of_a_token_is_refused_in_words(): void
    {
        $sent = ['token' => 'a-token', 'unique_id' => 'layla', 'email' => 'layla@example.test', 'medium' => 'google'];

        foreach (['token', 'unique_id'] as $field) {
            $this->postJson(self::DOORS['the address of the app'], [$field => ['a', 'b']] + $sent)->assertForbidden()->assertJsonPath('errors.0.code', $field);
        }
    }

    public function test_a_house_the_shop_has_said_no_to_and_a_suspended_customer_are_refused(): void
    {
        DB::table('users')->update(['is_active' => 0]);
        $this->assertNull($this->signsIn(address: self::DOORS['the address of older apps'], medium: 'google', answers: [$this->laylaAt('google')])->json('token'));

        DB::table('users')->update(['is_active' => 1]);
        $this->theShopSays(appClients: null, offers: ['google' => 0, 'facebook' => 1, 'apple' => 0]);
        foreach (self::DOORS as $address) {
            $this->assertNull($this->signsIn(address: $address, medium: 'google', answers: [$this->laylaAt('google')])->json('token'));
        }
        $this->assertSame(0, DB::table('oauth_access_tokens')->count());
    }

    /** @param array<string, int> $offers */
    private function theShopSays(?string $appClients, array $offers = ['google' => 1, 'facebook' => 1, 'apple' => 0]): void
    {
        $entry = static fn (string $medium): array => ['login_medium' => $medium, 'client_id' => 'our-website', 'client_secret' => 's', 'status' => 1] + ($appClients === null ? [] : [WhoAProviderVouchesFor::APP_CLIENTS => $appClients]);
        DB::table('business_settings')->updateOrInsert(['type' => 'social_login'], ['value' => json_encode([$entry('google'), $entry('facebook')])]);
        foreach (['social_media_for_login' => $offers, 'login_options' => ['manual_login' => 1, 'otp_login' => 0, 'social_login' => 1]] as $key => $value) {
            DB::table('login_setups')->updateOrInsert(['key' => $key], ['value' => json_encode($value)]);
        }
        Cache::flush();
    }

    /** @return array<string, mixed> */
    private function laylaAt(string $medium): array
    {
        return ['name' => 'Layla A', 'email' => 'layla@example.test'] + ($medium === 'google' ? ['sub' => 'layla', 'email_verified' => true] : ['id' => 'layla']);
    }

    /** @param list<array<string, mixed>> $answers */
    private function signsIn(string $address, string $medium, array $answers, string $token = 'a-token', string $uniqueId = 'layla'): TestResponse
    {
        $stack = HandlerStack::create(new MockHandler(array_map(static fn (array $answer): Response => new Response(200, [], json_encode($answer)), $answers)));
        $stack->push(Middleware::history($this->asked));
        $this->app->instance(Client::class, new Client(['handler' => $stack]));

        return $this->postJson($address, ['token' => $token, 'unique_id' => $uniqueId, 'email' => 'layla@example.test', 'medium' => $medium]);
    }
}
