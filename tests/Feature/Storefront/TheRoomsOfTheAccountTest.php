<?php

namespace Tests\Feature\Storefront;

use App\Http\Requests\Web\CustomerProfileUpdateRequest;
use App\Models\SupportTicket;
use App\Models\SupportTicketConv;
use App\Services\Referral\WhatAnInvitationPromises;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\StorefrontTestCase;
use Tests\Support\BuildsStorefrontCouponWorld;
use Tests\Support\BuildsStorefrontMoneyWorld;

/** What the rooms of the account say and take: the coupon that ends first stands first, an invitation promises what is paid, a ticket says who speaks next. */
class TheRoomsOfTheAccountTest extends StorefrontTestCase
{
    use BuildsStorefrontCouponWorld;
    use BuildsStorefrontMoneyWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createCheckoutPageTables();
        $this->buildStorefrontMoneyWorld();
        $this->buildStorefrontCouponWorld();
        session(['local' => 'en', 'direction' => 'ltr']);
    }

    public function test_a_guest_is_sent_to_the_door_of_the_account(): void
    {
        $this->get('/my-account')->assertRedirect(route('customer.auth.login'));
    }

    public function test_the_coupon_that_ends_first_is_the_first_on_the_page(): void
    {
        $this->giveCoupon(code: 'LATER', country: null, attributes: ['expire_date' => now()->addDays(20)->toDateString()]);
        $this->giveCoupon(code: 'SOONER', country: null, attributes: ['expire_date' => now()->addDays(2)->toDateString()]);
        $this->signIn($this->makeCustomer(['is_active' => 1]));

        $this->get('/user-coupons')->assertOk()->assertSeeInOrder(['SOONER', 'LATER']);
    }

    public function test_a_customer_whose_number_is_verified_saves_the_profile_without_sending_it(): void
    {
        $this->signIn($this->makeCustomer(['is_active' => 1, 'phone' => '+966500000001', 'is_phone_verified' => 1]));
        $request = CustomerProfileUpdateRequest::create('/user-account-update', 'POST', ['f_name' => 'Test', 'l_name' => 'Customer', 'phone' => '+966599999999']);
        (fn () => $this->prepareForValidation())->call($request);

        $this->assertSame('+966500000001', $request['phone']);
    }

    /** @return array<string, array{array<string, mixed>, string|null, array{figure: float, isShare: bool}|null}> */
    public static function offersForAFriend(): array
    {
        $offer = ['ref_earning_discount_status' => 1, 'discount_type' => 'percentage', 'discount_amount' => 15, 'validity' => 7, 'validity_type' => 'day'];

        return [
            'a share' => [$offer, null, ['figure' => 15.0, 'isShare' => true]],
            'a share in a market with money of its own' => [$offer, 'KW', ['figure' => 15.0, 'isShare' => true]],
            'a fixed sum' => [['discount_type' => 'flat'] + $offer, null, ['figure' => 15.0, 'isShare' => false]],
            'a fixed sum in a market with money of its own' => [['discount_type' => 'flat'] + $offer, 'KW', null],
            'nothing' => [['discount_amount' => 0] + $offer, null, null],
            'over the moment it is given' => [['validity' => 0] + $offer, null, null],
            'switched off' => [['ref_earning_discount_status' => 0] + $offer, null, null],
        ];
    }

    /** @param array<string, mixed> $offer */
    #[DataProvider('offersForAFriend')]
    public function test_an_invitation_promises_a_friend_only_what_the_settings_pay(array $offer, ?string $market, ?array $told): void
    {
        $this->keep('ref_earning_customer', json_encode($offer));

        $this->assertSame($told, $this->read(market: $market, promise: 'toTheFriend'));
    }

    public function test_an_invitation_promises_the_one_who_invites_nothing_while_nothing_is_paid(): void
    {
        $this->keep('ref_earning_exchange_rate', '0');
        $this->assertNull($this->read(market: null, promise: 'toTheOneWhoInvites'));

        $this->keep('ref_earning_exchange_rate', '5');
        $this->assertSame(5.0, $this->read(market: null, promise: 'toTheOneWhoInvites'));
    }

    /** @return array<string, array{string, list<int|null>, string}> */
    public static function ticketsAndWhoSpeaksNext(): array
    {
        return [
            'just sent' => ['open', [], 'open'],
            'answered by the desk' => ['open', [1], 'answered'],
            'asked again after the answer' => ['open', [1, null], 'open'],
            'being worked on' => ['pending', [], 'pending'],
            'closed after an answer' => ['close', [1], 'close'],
        ];
    }

    /** @param list<int|null> $desks who of the desk wrote each line, null for the customer */
    #[DataProvider('ticketsAndWhoSpeaksNext')]
    public function test_a_ticket_says_who_speaks_next(string $status, array $desks, string $state): void
    {
        $ticket = (new SupportTicket())->forceFill(['status' => $status]);
        $ticket->setRelation('conversations', collect($desks)->map(
            static fn (?int $desk, int $at) => (new SupportTicketConv())->forceFill(['id' => $at + 1, 'admin_id' => $desk])
        ));

        $this->assertSame($state, $ticket->stateForItsCustomer());
    }

    /** What the page of a market reads; null is the platform's own. */
    private function read(?string $market, string $promise): mixed
    {
        $read = static fn (): mixed => app(WhatAnInvitationPromises::class)->{$promise}();

        return $market === null ? $read() : $this->inStorefront($market, $read);
    }

    private function keep(string $type, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        clearWebConfigCacheKeys();
    }
}
