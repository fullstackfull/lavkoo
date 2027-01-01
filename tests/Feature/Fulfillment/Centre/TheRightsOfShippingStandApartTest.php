<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Http\Middleware\EnsureLogisticsRight;
use App\Models\Admin;
use App\Models\BusinessSetting;
use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Fulfillment\Centre\LogisticsRights;
use App\Services\Staff\EmployeeRoleModules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Route as Routes;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\BuildsAdminEmployees;

/** Booking, cancelling, bringing back, settling cash and changing an account are five rights, asked for where they stand once the shop says so. */
class TheRightsOfShippingStandApartTest extends FulfillmentTestCase
{
    use BuildsAdminEmployees;

    private const DOOR = '3rd_party_setup';

    public function test_every_right_can_be_given_by_the_form_of_a_role(): void
    {
        foreach (LogisticsRight::cases() as $right) {
            $this->assertContains($right->value, EmployeeRoleModules::all());
            $this->assertNotSame($right->labelKey(), translate($right->labelKey()));
        }
    }

    public function test_while_the_rights_are_not_apart_the_door_is_enough_as_before(): void
    {
        $this->actingAs($this->employeeHolding([self::DOOR]), 'admin');

        foreach (self::steps() as [$route, $with]) {
            $this->assertTrue($this->passes($route, $with), $route);
        }
    }

    #[DataProvider('steps')]
    public function test_each_step_asks_for_its_own_right_and_for_no_other(string $route, array $with, LogisticsRight $needed, array $sent = []): void
    {
        $this->setApart();

        $this->actingAs($this->employeeHolding([self::DOOR]), 'admin');
        $this->assertFalse($this->passes($route, $with, $sent), 'the door alone');
        $this->actingAs($this->employeeHolding([self::DOOR, ...array_diff(array_keys(LogisticsRight::all()), [$needed->value])]), 'admin');
        $this->assertFalse($this->passes($route, $with, $sent), 'every right but this one');
        $this->actingAs($this->employeeHolding([self::DOOR, $needed->value]), 'admin');
        $this->assertTrue($this->passes($route, $with, $sent), 'this right');
        $this->actingAs(Admin::findOrFail(1), 'admin');
        $this->assertTrue($this->passes($route, $with, $sent), 'the owner');
    }

    public static function steps(): array
    {
        return [
            'an account of OTO is changed' => ['oto.update', ['account' => 1], LogisticsRight::Accounts],
            'an account of M5AZN is changed' => ['update', ['provider' => 'm5azn'], LogisticsRight::Accounts],
            'a new secret of the messages' => ['rotate-secret', ['provider' => 'm5azn'], LogisticsRight::Secrets],
            'a parcel is made' => ['oto.parcels.make', ['order' => 1], LogisticsRight::Book],
            'a parcel is booked again' => ['oto.parcels.book-again', ['id' => 1], LogisticsRight::Book],
            'a shipment is released' => ['fulfillments.action', ['id' => 1, 'action' => 'release'], LogisticsRight::Book],
            'a shipment is cancelled' => ['fulfillments.action', ['id' => 1, 'action' => 'cancel'], LogisticsRight::Cancel],
            'goods are asked back' => ['oto.parcels.returns', ['id' => 1], LogisticsRight::Return],
            'money is told to have reached the bank' => ['desk.money.bank', ['carrier' => 'oto', 'movement' => 1], LogisticsRight::Cash],
        ];
    }

    public function test_a_typed_key_asks_for_the_right_of_the_keys_as_well_and_an_empty_field_does_not(): void
    {
        $this->setApart();
        $this->actingAs($this->employeeHolding([self::DOOR, LogisticsRight::Accounts->value]), 'admin');

        $this->assertTrue($this->passes('oto.update', ['account' => 1], ['secrets' => ['refresh_token' => '', 'webhook_secret' => null]]));
        $this->assertTrue($this->passes('update', ['provider' => 'm5azn'], ['email' => '', 'password' => '']));
        $this->assertFalse($this->passes('oto.update', ['account' => 1], ['secrets' => ['refresh_token' => 'typed']]));
        $this->assertFalse($this->passes('oto.update', ['account' => 1], ['forget' => ['refresh_token']]));
        $this->assertFalse($this->passes('update', ['provider' => 'm5azn'], ['password' => 'typed']));
        $this->assertFalse($this->passes('update', ['provider' => 'm5azn'], ['clear_secrets' => ['password']]));
    }

    public function test_looking_asks_for_nothing_new_and_neither_does_asking_how_a_parcel_stands(): void
    {
        $this->setApart();
        $this->actingAs($this->employeeHolding([self::DOOR]), 'admin');

        $this->assertTrue($this->passes('fulfillments.index', [], method: 'GET'));
        $this->assertTrue($this->passes('oto.show', ['account' => 1], method: 'GET'));
        $this->assertTrue($this->passes('fulfillments.action', ['id' => 1, 'action' => 'refresh']));
    }

    public function test_the_guard_stands_on_every_page_of_the_carriers(): void
    {
        foreach (Routes::getRoutes()->getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'admin.fulfillment-providers.')) {
                $this->assertNotEmpty(array_filter($route->gatherMiddleware(), static fn (mixed $one): bool => is_string($one) && str_starts_with($one, EnsureLogisticsRight::class)), $route->getName());
            }
        }
    }

    private function setApart(): void
    {
        BusinessSetting::query()->updateOrInsert(['type' => LogisticsRights::SETTING], ['value' => '1']);
        clearWebConfigCacheKeys();
    }

    private function passes(string $route, array $with, array $sent = [], string $method = 'POST'): bool
    {
        $request = Request::create(route('admin.fulfillment-providers.' . $route, $with), $method, $sent);
        $request->setRouteResolver(static fn () => Route::getRoutes()->match($request));

        return collect(app(LogisticsRights::class)->neededFor(request: $request))->every(static fn (LogisticsRight $right): bool => app(LogisticsRights::class)->may(right: $right));
    }
}
