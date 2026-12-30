<?php

namespace Tests\Feature\Security;

use App\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\UnencryptedToken;
use Tests\Support\BuildsRestCustomerAuthSchema;
use Tests\TestCase;

/**
 * The customer API takes a token only as the token of the customer the shop gave it to. The signature proves that the shop's key wrote it;
 * whose it is stands in the shop's own record.
 */
class ATokenOpensOnlyItsOwnCustomersAccountTest extends TestCase
{
    use BuildsRestCustomerAuthSchema;

    private const URI = '/api/v1/customer/compare/list';

    private const OWNER = 5;

    private const SOMEBODY_ELSE = 6;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildRestCustomerAuthSchema();
        foreach ([self::OWNER, self::SOMEBODY_ELSE] as $id) {
            DB::table('users')->insert(['id' => $id, 'f_name' => 'Customer', 'email' => "c$id@example.test", 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        Route::middleware('auth:api')->get('/api/test/who-am-i', static fn () => ['id' => request()->user()->id]);
    }

    public function test_the_customer_the_token_was_given_to_is_let_in(): void
    {
        $this->ask($this->tokenOf(self::OWNER))->assertOk()->assertExactJson(['id' => self::OWNER]);
    }

    public function test_a_well_signed_token_that_names_another_customer_is_refused(): void
    {
        $token = $this->signed(numberOf: $this->tokenOf(self::OWNER), names: self::SOMEBODY_ELSE);

        $this->ask($token)->assertUnauthorized();
        $this->withHeaders(['Authorization' => "Bearer $token", 'Accept' => 'application/json'])->getJson(self::URI)->assertUnauthorized();
    }

    /** What is signed again for its own customer is let in, so the case above is refused for the name and for nothing else about it. */
    public function test_the_same_token_signed_for_its_own_customer_is_let_in(): void
    {
        $this->ask($this->signed(numberOf: $this->tokenOf(self::OWNER), names: self::OWNER))->assertOk();
    }

    public function test_a_token_the_shop_has_revoked_or_let_expire_is_refused(): void
    {
        $revoked = $this->tokenOf(self::OWNER);
        DB::table('oauth_access_tokens')->update(['revoked' => 1]);
        $this->ask($revoked)->assertUnauthorized();

        $expired = $this->tokenOf(self::SOMEBODY_ELSE);
        DB::table('oauth_access_tokens')->update(['revoked' => 0, 'expires_at' => now()->subMinute()]);
        $this->ask($expired)->assertUnauthorized();
    }

    public function test_the_token_of_a_blocked_customer_is_refused(): void
    {
        $token = $this->tokenOf(self::OWNER);
        DB::table('users')->where('id', self::OWNER)->update(['is_active' => 0]);

        $this->ask($token)->assertUnauthorized();
    }

    /** The two questions are answered from the rows Passport reads anyway. */
    public function test_asking_whose_token_it_is_costs_no_read_of_the_token_or_the_customer(): void
    {
        $token = $this->tokenOf(self::OWNER);
        DB::enableQueryLog();
        $this->ask($token)->assertOk();
        $read = static fn (string $table): int => collect(DB::getQueryLog())->filter(static fn (array $query): bool => preg_match('/from ["`]' . $table . '["`]/', $query['query']) === 1)->count();

        $this->assertSame(2, $read('oauth_access_tokens'), 'Passport itself reads the token twice');
        $this->assertSame(1, $read('users'));
    }

    private function ask(string $token): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => "Bearer $token"])->getJson('/api/test/who-am-i');
    }

    private function tokenOf(int $customerId): string
    {
        return User::query()->findOrFail($customerId)->createToken('test')->accessToken;
    }

    /** A token under the shop's own signature, with the number of the one given and the customer named. */
    private function signed(string $numberOf, int $names): string
    {
        $jwt = Configuration::forAsymmetricSigner(new Sha256(), InMemory::plainText(config('passport.private_key')), InMemory::plainText(config('passport.public_key')));
        /** @var UnencryptedToken $original */
        $original = $jwt->parser()->parse($numberOf);

        return $jwt->builder()
            ->permittedFor(...(array) $original->claims()->get('aud'))
            ->identifiedBy($original->claims()->get('jti'))
            ->issuedAt(new DateTimeImmutable())
            ->canOnlyBeUsedAfter(new DateTimeImmutable('-1 minute'))
            ->expiresAt(new DateTimeImmutable('+1 day'))
            ->relatedTo((string) $names)
            ->withClaim('scopes', [])
            ->getToken($jwt->signer(), $jwt->signingKey())
            ->toString();
    }
}
