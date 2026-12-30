<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\VerifyCsrfToken;
use App\Jobs\TellTheFormerAddress;
use App\Services\Identity\PasswordOfAProviderAccount;
use App\Services\Identity\ProofBeforeAWeightyChange;
use RuntimeException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** An open session is no proof: a new password, another e-mail or another number needs the present password or a sign-in of a moment ago (SEC-08). */
final class AWeightyChangeOfAnAccountIsProvenTest extends TestCase
{
    use OpensTheWholeShop;

    private const PASSWORD = 'The-present-one-1';

    private const TOKEN = 'the-token-the-app-of-this-customer-holds';

    private const FORM = ['f_name' => 'Layla', 'l_name' => 'A', 'phone' => '+966500000005', 'email' => 'layla@example.test'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class, VerifyCsrfToken::class]);
        Cache::flush();
        Bus::fake([TellTheFormerAddress::class]);
        DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->update(['password' => bcrypt(self::PASSWORD), 'is_active' => 1, 'email' => self::FORM['email'], 'phone' => self::FORM['phone'], 'is_phone_verified' => 0, 'social_id' => null]);
        $this->signIn();
        $this->signedInAgo(minutes: 60);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{string, array<string, string>}> */
    public static function weightyChanges(): array
    {
        $changes = [
            'a new password' => ['password' => 'Another-one-22', 'confirm_password' => 'Another-one-22'],
            'another e-mail address' => ['email' => 'other@example.test'],
            'no e-mail address any more' => ['email' => ''],
            'another number' => ['phone' => '+966500000099'],
        ];
        $cases = [];
        foreach (['the website', 'the app'] as $door) {
            foreach ($changes as $name => $change) {
                $cases["$door: $name"] = [$door, $change];
            }
        }

        return $cases;
    }

    /** @param array<string, string> $change */
    #[DataProvider('weightyChanges')]
    public function test_it_is_refused_without_proof_and_made_with_the_present_password(string $door, array $change): void
    {
        $before = $this->account();

        $this->assertRefused($door, $this->sends($door, $change));
        $this->assertRefused($door, $this->sends($door, $change + ['current_password' => 'Not-the-one-1']));
        $this->assertEquals($before, $this->account());
        Bus::assertNotDispatched(TellTheFormerAddress::class);

        $this->assertMade($door, $this->sends($door, $change + ['current_password' => self::PASSWORD]));
        $this->assertNotEquals($before, $this->account());
        Bus::assertDispatchedTimes(TellTheFormerAddress::class, array_key_exists('email', $change) ? 1 : 0);
    }

    /** @return array<string, array{string}> */
    public static function doors(): array
    {
        return ['the website' => ['the website'], 'the app' => ['the app']];
    }

    #[DataProvider('doors')]
    public function test_what_does_not_weigh_is_changed_as_before(string $door): void
    {
        $this->assertMade($door, $this->sends($door, ['f_name' => 'Leila', 'email' => 'Layla@Example.test']));

        $this->assertSame('Leila', $this->account()->f_name);
        Bus::assertNotDispatched(TellTheFormerAddress::class);
    }

    /** The account page writes the number without a plus, and the app with one or with blanks. */
    #[DataProvider('doors')]
    public function test_the_same_number_written_in_another_way_is_no_change(string $door): void
    {
        foreach (['966500000005', '+966 50 000 0005', '0500000005', self::FORM['phone']] as $written) {
            $this->assertMade($door, $this->sends($door, ['phone' => $written]));
            Auth::guard('customer')->user()->refresh();
        }
    }

    /** An account is opened by its number, so the first one weighs as much as another. */
    #[DataProvider('doors')]
    public function test_a_first_number_wants_the_proof_too(string $door): void
    {
        DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->update(['phone' => null]);
        $this->signIn()->refresh();

        $this->assertRefused($door, $this->sends($door, []));
        $this->assertNull($this->account()->phone);

        $this->assertMade($door, $this->sends($door, ['current_password' => self::PASSWORD]));
        $this->assertSame(self::FORM['phone'], $this->account()->phone);
    }

    /** The change is made by then: a mail server that refuses the letter is reported, and whoever asked is answered as always. */
    #[DataProvider('doors')]
    public function test_a_letter_that_cannot_be_sent_spoils_no_answer(string $door): void
    {
        Bus::swap(Bus::getFacadeRoot()->dispatcher);
        config(['queue.default' => 'sync']);
        DB::table('business_settings')->updateOrInsert(['type' => 'mail_config'], ['value' => json_encode(['status' => 1])]);
        Cache::flush();
        Exceptions::fake();
        Mail::shouldReceive('send')->once()->andThrow(new RuntimeException('The mail server refuses.'));

        $this->assertMade($door, $this->sends($door, ['email' => 'other@example.test', 'current_password' => self::PASSWORD]));

        $this->assertSame('other@example.test', $this->account()->email);
        Exceptions::assertReported(RuntimeException::class);
    }

    /** The way of a customer who came in through Google, and of an app that has no field for the present password. */
    #[DataProvider('doors')]
    public function test_whoever_signed_in_a_moment_ago_is_not_asked(string $door): void
    {
        DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->update(['password' => PasswordOfAProviderAccount::nobodyKnows(), 'social_id' => 'layla']);
        $this->signedInAgo(minutes: ProofBeforeAWeightyChange::MINUTES_A_SIGN_IN_COUNTS - 1);

        $this->assertMade($door, $this->sends($door, ['password' => 'Another-one-22', 'confirm_password' => 'Another-one-22']));

        $this->assertTrue(Hash::check('Another-one-22', $this->account()->password));
    }

    #[DataProvider('doors')]
    public function test_the_present_password_is_not_there_to_be_guessed_and_whoever_tried_too_often_is_told_how_long_to_wait(string $door): void
    {
        $sends = fn (string $password): TestResponse => $this->sends($door, ['email' => 'other@example.test', 'current_password' => $password]);
        foreach (range(1, 4) as $try) {
            $this->assertRefused($door, $sends("Guess-$try"));
        }

        foreach (['Guess-5', self::PASSWORD] as $password) {
            $this->assertRefused($door, $sends($password), strtr(translate('too_many_wrong_passwords_wait_:minutes_minutes_and_try_again'), [':minutes' => '15']));
        }
        $this->travel(ProofBeforeAWeightyChange::MINUTES_A_SIGN_IN_COUNTS)->minutes();
        $this->travel(1)->seconds();
        $this->assertMade($door, $sends(self::PASSWORD));
    }

    #[DataProvider('doors')]
    public function test_a_new_password_is_as_long_as_the_shop_asks_everywhere(string $door): void
    {
        $answer = $this->sends($door, ['password' => 'Short-1', 'confirm_password' => 'Short-1', 'current_password' => self::PASSWORD]);

        $door === 'the app' ? $answer->assertForbidden()->assertJsonPath('errors.0.error_code', 'password') : $answer->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check(self::PASSWORD, $this->account()->password));
    }

    public function test_the_page_has_the_field_and_the_letter_goes_to_the_former_address(): void
    {
        $this->get('/user-account')->assertOk()->assertSee('name="current_password"', false)->assertSee(translate('your_present_password'));

        DB::table('business_settings')->updateOrInsert(['type' => 'mail_config'], ['value' => json_encode(['status' => 1])]);
        Cache::flush();
        Mail::shouldReceive('send')->once()->withArgs(static fn (string $view, array $words): bool => view($view, $words)->render() !== '' && $words['subject'] === 'Changed');
        (new TellTheFormerAddress('layla@example.test', 'Changed', 'It was changed.'))->handle();
    }

    /** @param array<string, string> $change */
    private function sends(string $door, array $change): TestResponse
    {
        return $door === 'the app'
            ? $this->putJson('/api/v1/customer/update-profile', $change + self::FORM, ['Authorization' => 'Bearer of-this-customer'])
            : $this->from('/user-account')->post('/user-account-update', $change + self::FORM);
    }

    private function assertRefused(string $door, TestResponse $answer, ?string $sentence = null): void
    {
        $sentence ??= ProofBeforeAWeightyChange::sentence();
        $door === 'the app'
            ? $answer->assertForbidden()->assertJsonPath('errors.0.message', $sentence)
            : $answer->assertRedirect('/user-account')->assertSessionHasErrors(['current_password' => $sentence]);
    }

    private function assertMade(string $door, TestResponse $answer): void
    {
        $door === 'the app' ? $answer->assertOk() : $answer->assertRedirect()->assertSessionHasNoErrors();
    }

    private function account(): object
    {
        return DB::table('users')->find(WholeShop::CUSTOMER_ID, ['f_name', 'email', 'phone', 'password']);
    }

    private function signedInAgo(int $minutes): void
    {
        $at = now()->subMinutes($minutes);
        DB::table('oauth_access_tokens')->where('id', self::TOKEN)->update(['created_at' => $at]);
        $token = Auth::guard('api')->user()?->token();
        $token?->forceFill(['created_at' => $at]);
        $this->withSession(['signed_in_at_customer' => $at->timestamp]);
    }
}
