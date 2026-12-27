<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/**
 * The sign-in library brings fifteen addresses of its own, for programs of third parties. Nobody gives such a program out here, so none of them hands
 * anything over: not to a visitor, and not to a customer who is signed in on the website or in the app.
 */
class TheAddressesOfTheSignInServerOpenNothingTest extends TestCase
{
    use OpensTheWholeShop;

    private const KEPT = ['oauth_access_tokens', 'oauth_auth_codes', 'oauth_clients', 'oauth_personal_access_clients', 'oauth_refresh_tokens'];

    private const ASKED_FOR = ['name' => 'Mine', 'redirect' => 'https://example.test/back', 'scopes' => [], 'confidential' => true];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{string, string}> */
    public static function addresses(): array
    {
        $addresses = [
            ['GET', 'oauth/authorize'], ['POST', 'oauth/authorize'], ['DELETE', 'oauth/authorize'],
            ['GET', 'oauth/clients'], ['POST', 'oauth/clients'], ['PUT', 'oauth/clients/1'], ['DELETE', 'oauth/clients/1'],
            ['GET', 'oauth/personal-access-tokens'], ['POST', 'oauth/personal-access-tokens'], ['DELETE', 'oauth/personal-access-tokens/1'],
            ['GET', 'oauth/scopes'], ['GET', 'oauth/tokens'], ['DELETE', 'oauth/tokens/1'],
            ['POST', 'oauth/token'], ['POST', 'oauth/token/refresh'],
        ];

        return array_combine(array_map(static fn (array $address): string => implode(' ', $address), $addresses), $addresses);
    }

    #[DataProvider('addresses')]
    public function test_nobody_is_given_anything(string $method, string $address): void
    {
        $before = $this->whatIsKept();
        $this->withSession(['_token' => 'of-this-visit'])->withHeader('X-CSRF-TOKEN', 'of-this-visit');

        $asked = [$this->json($method, $address, self::ASKED_FOR)];
        $this->signIn();
        $asked[] = $this->json($method, $address, self::ASKED_FOR);

        foreach ($asked as $answer) {
            $this->assertContains($answer->getStatusCode(), [400, 401], $answer->getContent());
            $this->assertArrayNotHasKey('access_token', (array) $answer->json());
        }
        $this->assertSame($before, $this->whatIsKept());
    }

    public function test_these_are_all_the_addresses_there_are(): void
    {
        $registered = collect(Route::getRoutes()->getRoutes())->filter(static fn ($route): bool => str_starts_with($route->uri(), 'oauth/'));

        $this->assertCount(count(self::addresses()), $registered);
    }

    /** @return array<string, int> */
    private function whatIsKept(): array
    {
        return array_combine(self::KEPT, array_map(static fn (string $table): int => DB::table($table)->count(), self::KEPT));
    }
}
