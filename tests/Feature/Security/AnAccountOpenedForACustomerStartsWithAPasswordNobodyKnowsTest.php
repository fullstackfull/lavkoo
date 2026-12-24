<?php

namespace Tests\Feature\Security;

use App\Events\CustomerRegistrationEvent;
use Closure;
use Illuminate\Hashing\BcryptHasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * An account that somebody else opens for a customer starts with a password nobody knows (A2-06).
 *
 * The platform's staff, a shop at its till and a shop in its app open an account for the person in front of them. That person has not chosen
 * a password yet, so the account is given a secret of its own that is told to nobody -- not on the screen, not in the answer and not in the
 * mail -- and the customer sets their own through the ordinary reset, or signs in with a code that is sent to their number.
 *
 * `gcc:identity:count-shared-password` is how an operator reads whether the accounts that are there already keep the same rule. It counts,
 * and lists nobody.
 */
final class AnAccountOpenedForACustomerStartsWithAPasswordNobodyKnowsTest extends CustomerAccountPathsTestCase
{
    private const NUMBERS = ['0551234567', '0552345678', '0553456789'];

    private const COUNT = 'gcc:identity:count-shared-password';

    private const PROMPT = 'The password to count (hidden, and written nowhere)';

    /** Shorter than this and it could be tried out. */
    private const LONG_ENOUGH = 40;

    /** @var list<string> what was hashed, in the order it was hashed */
    private array $hashed = [];

    /** @return array<string, array{string}> */
    public static function everyWayToOpenAnAccountForSomebodyElse(): array
    {
        return ['the admin panel' => ['addInTheAdminPanel'], 'the till' => ['addInTheVendorPanel'], 'the seller app' => ['addInTheSellerApp']];
    }

    #[DataProvider('everyWayToOpenAnAccountForSomebodyElse')]
    public function test_every_account_starts_with_a_secret_of_its_own_and_nobody_is_told_it(string $path): void
    {
        $this->rememberWhatIsHashed();

        $told = implode('', array_map(fn (string $phone): string => $this->{$path}($phone)->assertOk()->getContent(), self::NUMBERS));
        $told .= $this->theMailsThatWereSent(count(self::NUMBERS));

        $this->assertCount(count(self::NUMBERS), array_unique($this->hashed), 'a new secret for every account');
        foreach (DB::table('users')->orderBy('id')->pluck('password') as $account => $password) {
            $secret = $this->hashed[$account];

            $this->assertTrue(password_verify($secret, $password), 'the secret that was made is the one the account has');
            $this->assertGreaterThanOrEqual(self::LONG_ENOUGH, strlen($secret));
            $this->assertStringNotContainsString($secret, $told);
            $this->assertStringNotContainsString($password, $told);
            $this->assertFalse(password_verify(self::TYPED_AT_THE_SCREEN, $password), 'nobody chooses it for the customer');
        }
    }

    public function test_the_count_says_how_many_accounts_open_with_one_password_and_names_nobody(): void
    {
        $shared = Hash::make('one word for many');
        $this->accountsWithThePasswords([...array_fill(0, 501, $shared), Hash::make('a word of their own'), 'no hash at all', '', null]);
        $before = DB::table('users')->orderBy('id')->get()->all();

        $this->artisan(self::COUNT)
            ->expectsQuestion(self::PROMPT, 'one word for many')
            ->expectsOutputToContain('501 of 503 customer accounts open with that password.')
            ->doesntExpectOutputToContain('Huda')
            ->doesntExpectOutputToContain('huda')
            ->doesntExpectOutputToContain('+96655')
            ->doesntExpectOutputToContain('one word for many')
            ->assertSuccessful();

        $this->assertEquals($before, DB::table('users')->orderBy('id')->get()->all(), 'and it changed nothing');
    }

    public function test_nothing_is_counted_when_nothing_is_typed(): void
    {
        $this->accountsWithThePasswords([Hash::make('')]);

        $this->artisan(self::COUNT)->expectsQuestion(self::PROMPT, '')->doesntExpectOutputToContain('customer accounts open')->assertFailed();
    }

    /** @param list<?string> $passwords as they are stored */
    private function accountsWithThePasswords(array $passwords): void
    {
        DB::table('users')->insert(array_map(static fn (int $number, ?string $password): array => [
            'f_name' => 'Huda', 'email' => "huda{$number}@example.test", 'phone' => '+96655' . (1000000 + $number), 'password' => $password,
        ], array_keys($passwords), $passwords));
    }

    private function rememberWhatIsHashed(): void
    {
        $remember = function (string $secret): void {
            $this->hashed[] = $secret;
        };
        Hash::extend('remembering', static fn (): BcryptHasher => new class($remember) extends BcryptHasher {
            public function __construct(private readonly Closure $remember)
            {
                parent::__construct(['rounds' => 4]);
            }

            public function make($value, array $options = []): string
            {
                ($this->remember)($value);

                return parent::make($value, $options);
            }
        });
        config(['hashing.driver' => 'remembering']);
    }

    private function theMailsThatWereSent(int $times): string
    {
        $written = '';
        Event::assertDispatchedTimes(CustomerRegistrationEvent::class, $times);
        Event::assertDispatched(CustomerRegistrationEvent::class, static function (CustomerRegistrationEvent $mail) use (&$written): bool {
            $written .= json_encode(get_object_vars($mail), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            return true;
        });

        return $written;
    }
}
