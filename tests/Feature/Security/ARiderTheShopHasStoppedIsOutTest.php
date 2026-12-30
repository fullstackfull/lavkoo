<?php

namespace Tests\Feature\Security;

use App\Contracts\Repositories\DeliveryManRepositoryInterface;
use App\Models\DeliveryMan;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Testing\TestResponse;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** Whether a rider may work is said by the shop, and a rider it has stopped is out of the app at once (SEC-04). */
final class ARiderTheShopHasStoppedIsOutTest extends TestCase
{
    use OpensTheWholeShop;

    private const PASSWORD = 'a-password-of-a-rider-1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware(ThrottleRequests::class);
        DeliveryMan::query()->whereKey(WholeShop::RIDER_ID)->update(['is_active' => 1, 'is_online' => 1, 'phone' => '555000111', 'country_code' => '+966', 'password' => bcrypt(self::PASSWORD)]);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_app_of_a_stopped_rider_is_answered_as_signed_out(): void
    {
        $token = $this->signsIn()->assertOk()->json('token');
        $this->asks('info', $token)->assertOk();

        $this->shopSays(['is_active' => 0]);

        $this->asks('info', $token)->assertUnauthorized()->assertJsonStructure(['auth-001']);
        $this->signsIn()->assertUnauthorized();

        $this->shopSays(['is_active' => 1]);
        $this->asks('info', $token)->assertUnauthorized();
        $this->signsIn()->assertOk();
    }

    public function test_a_rider_does_not_open_their_own_door_again(): void
    {
        $token = $this->signsIn()->json('token');
        $sleeping = DeliveryMan::query()->findOrFail(WholeShop::RIDER_ID)->auth_token;
        $this->shopSays(['is_active' => 0]);
        DeliveryMan::query()->whereKey(WholeShop::RIDER_ID)->update(['auth_token' => $sleeping]);

        $this->postJson('/api/v2/delivery-man/change-status', ['status' => 1], ['Authorization' => "Bearer $token"])->assertUnauthorized();

        $this->assertSame(0, DeliveryMan::query()->findOrFail(WholeShop::RIDER_ID)->is_active);
    }

    public function test_a_rider_goes_off_duty_and_on_again_and_stays_signed_in(): void
    {
        $token = $this->signsIn()->json('token');

        foreach ([0, 1] as $duty) {
            $this->postJson('/api/v2/delivery-man/change-status', ['status' => $duty], ['Authorization' => "Bearer $token"])->assertOk()->assertExactJson(['Status changed successfully']);
            $rider = DeliveryMan::query()->findOrFail(WholeShop::RIDER_ID);
            $this->assertSame([1, $duty], [$rider->is_active, $rider->is_online]);
        }
        $this->asks('info', $token)->assertOk();
    }

    public function test_a_password_the_shop_gives_ends_the_sign_in_and_one_the_rider_chooses_in_the_app_does_not(): void
    {
        $token = $this->signsIn()->json('token');
        $this->shopSays(['l_name' => 'Another']);
        $this->asks('info', $token)->assertOk();

        $rider = DeliveryMan::query()->findOrFail(WholeShop::RIDER_ID);
        $rider->keepsTheirSignIn = true;
        $rider->update(['password' => bcrypt('chosen-in-the-app-2')]);
        $this->asks('info', $token)->assertOk();

        $this->shopSays(['password' => bcrypt('given-by-the-shop-3')]);
        $this->asks('info', $token)->assertUnauthorized();
    }

    private function shopSays(array $data): void
    {
        $this->assertTrue(app(DeliveryManRepositoryInterface::class)->update(id: (string) WholeShop::RIDER_ID, data: $data));
    }

    private function signsIn(): TestResponse
    {
        return $this->postJson('/api/v2/delivery-man/auth/login', ['phone' => '555000111', 'country_code' => '+966', 'password' => self::PASSWORD]);
    }

    private function asks(string $what, string $token): TestResponse
    {
        return $this->getJson("/api/v2/delivery-man/$what", ['Authorization' => "Bearer $token"]);
    }
}
