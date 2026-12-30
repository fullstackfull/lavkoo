<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Seller;
use App\Services\Identity\ProofBeforeAWeightyChange;
use App\Services\Identity\SignInOfAnApp;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** As for a customer: an open session, or an app that is signed in, is no proof that whoever replaces the password of a shop is its owner (SEC-08). */
final class ANewPasswordOfAShopIsProvenTest extends TestCase
{
    use OpensTheWholeShop;

    private const PRESENT = 'The-present-one-1!';

    private const NEW = 'Another-one-22!';

    private const ROW = ['f_name' => 'A', 'l_name' => 'B', 'phone' => '0555555555', 'bank_name' => 'N', 'branch' => 'N', 'account_no' => '1', 'holder_name' => 'H'];

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class, VerifyCsrfToken::class]);
        View::share('errors', new ViewErrorBag());
        Cache::flush();
        DB::table('sellers')->where('id', WholeShop::SHOP_ID)->update(self::ROW + ['password' => bcrypt(self::PRESENT), 'status' => 'approved']);
        $this->token = app(SignInOfAnApp::class)->begin(person: $this->seller());
        $this->actingAs($this->seller(), 'seller');
        $this->withSession(['signed_in_at_seller' => now()->timestamp]);
        $this->travel(ProofBeforeAWeightyChange::MINUTES_A_SIGN_IN_COUNTS + 1)->minutes();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{string, string|null}> the door, and where its refusal has the sentence */
    public static function doors(): array
    {
        return ['the panel' => ['panel', 'errors.current_password.0'], 'the app' => ['v3', 'errors.0.message'], 'older apps' => ['v2', 'errors.0.message']];
    }

    #[DataProvider('doors')]
    public function test_it_is_refused_in_words_without_the_present_one_and_made_with_it(string $door, string $sentence): void
    {
        foreach ([[], ['current_password' => 'Not-the-one-1!']] as $proof) {
            $answer = $this->sends($door, ['password' => self::NEW, 'f_name' => 'Taken'] + $proof);

            $this->assertSame($door === 'panel' ? 422 : 403, $answer->getStatusCode());
            $this->assertSame(ProofBeforeAWeightyChange::sentence(), $answer->json($sentence));
            if ($door !== 'panel') {
                $this->assertSame([ProofBeforeAWeightyChange::sentence(), 'current_password'], [$answer->json('message'), $answer->json('errors.0.error_code')], 'as a customer is answered, and as an older app reads it');
            }
        }
        $this->assertTrue(Hash::check(self::PRESENT, $this->seller()->password));
        $this->assertSame('A', $this->seller()->f_name, 'nothing of it is saved');

        $this->sends($door, ['password' => self::NEW, 'current_password' => self::PRESENT])->assertOk();
        $this->assertTrue(Hash::check(self::NEW, $this->seller()->password));
    }

    #[DataProvider('doors')]
    public function test_after_too_many_wrong_ones_it_says_how_long_to_wait(string $door, string $sentence): void
    {
        foreach (range(1, 5) as $try) {
            $this->sends($door, ['password' => self::NEW, 'current_password' => "Guess-$try"]);
        }
        $this->travel(290)->seconds();

        $told = $this->sends($door, ['password' => self::NEW, 'current_password' => self::PRESENT])->json($sentence);

        $this->assertSame(strtr(translate('too_many_wrong_passwords_wait_:minutes_minutes_and_try_again'), [':minutes' => '11']), $told);
        $this->travel(11)->minutes();
        $this->sends($door, ['password' => self::NEW, 'current_password' => self::PRESENT])->assertOk();
    }

    /** The way of a release of the app that has no field for the present password. */
    #[DataProvider('doors')]
    public function test_whoever_signed_in_a_moment_ago_is_not_asked(string $door): void
    {
        $this->token = app(SignInOfAnApp::class)->begin(person: $this->seller());
        $this->withSession(['signed_in_at_seller' => now()->timestamp]);
        $this->travel(ProofBeforeAWeightyChange::MINUTES_A_SIGN_IN_COUNTS - 1)->minutes();

        $this->sends($door, ['password' => self::NEW])->assertOk();

        $this->assertTrue(Hash::check(self::NEW, $this->seller()->password));
    }

    public function test_a_profile_that_is_saved_without_a_new_password_is_saved_as_before(): void
    {
        foreach (['v3', 'v2'] as $door) {
            $this->sends($door, ['f_name' => "Through $door"])->assertOk();
            $this->assertSame("Through $door", $this->seller()->f_name);
        }
    }

    public function test_the_page_has_the_field(): void
    {
        $this->get('/vendor/profile/update/' . WholeShop::SHOP_ID . '?tab=password')->assertOk()->assertSee('name="current_password"', false)->assertSee(translate('your_present_password'));
    }

    /** @param array<string, string> $changed */
    private function sends(string $door, array $changed): TestResponse
    {
        return $door === 'panel'
            ? $this->patchJson('/vendor/profile/update/' . WholeShop::SHOP_ID, ['confirm_password' => self::NEW] + $changed)
            : $this->putJson("/api/$door/seller/seller-update", $changed + self::ROW, ['Authorization' => "Bearer $this->token"]);
    }

    private function seller(): Seller
    {
        return Seller::query()->findOrFail(WholeShop::SHOP_ID);
    }
}
