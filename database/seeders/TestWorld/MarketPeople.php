<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

use App\Services\Localization\LanguageOfAFolder;
use Illuminate\Support\Facades\DB;

/** The sellers, customers, couriers and employees of a market. */
final class MarketPeople
{
    /** What a seller's own employees may do, by the name of their role. */
    private const SHOP_ROLES = ['Shop manager' => ['orders.view', 'orders.manage', 'products.view', 'products.manage', 'inventory.manage', 'promotions.manage'], 'Packer' => ['orders.view']];

    /** Sellers of a market that also sell in the next one. */
    private const SELLERS_ABROAD = 2;

    /** Where a line of mobile numbers of each kind of person begins, so that no two people share one. */
    private const LINES = ['seller' => 1, 'staff' => 200, 'courier' => 400, 'customer' => 1000];

    public function __construct(private readonly MarketStage $stage)
    {
    }

    public function build(): void
    {
        $this->sellers();
        $this->sellersFromTheMarketBefore();
        $this->customers();
        $this->couriers();
        $this->employees();
    }

    private function sellers(): void
    {
        $dice = $this->stage->dice('sellers');
        $market = $this->stage->market;
        $brands = array_keys(Goods::BRANDS);

        for ($number = 1; $number <= $this->stage->size->shops(); $number++) {
            $place = $market->address($number);
            $stamps = MarketStage::at($this->stage->daysAgo($this->stage->size->days() + $dice->between(30, 200), $dice));
            $commission = $dice->oneOf([5, 7.5, 10, 12]);
            [$first, $firstInArabic, $family, $familyInArabic] = $this->name($dice);
            $seller = $this->stage->rows->add('sellers', [
                'f_name' => $first, 'l_name' => $family, 'email' => $this->stage->mail("seller{$number}"), 'phone' => $this->stage->mobile(self::LINES['seller'] + $number), 'country_code' => '+' . $market->diallingCode,
                'password' => $this->stage->passwordHash, 'status' => $number === $this->stage->size->shops() ? 'suspended' : 'approved', 'pos_status' => 1, 'sales_commission_percentage' => $commission,
                'bank_name' => 'Invented Bank', 'branch' => $place['city'], 'holder_name' => "{$first} {$family}", 'account_no' => "TEST-{$market->code}-{$number}", 'app_language' => $number % 2 === 0 ? 'en' : LanguageOfAFolder::ofTheShopsArabic(), 'image' => Pictures::nameOf(scene: 'gifts', number: $number),
            ] + $stamps);
            $brand = $brands[($number * 5 + ord($market->code[0])) % count($brands)];
            $shop = $this->stage->rows->add('shops', PlatformWorld::shop(
                sellerId: $seller, authorType: 'vendor', name: "{$brand} shop {$number} {$market->name}", slug: strtolower("shop-{$number}-{$market->code}"), address: $place['address'],
                contact: $this->stage->mobile(self::LINES['seller'] + $number), picture: Pictures::nameOf(scene: array_column(Goods::SHELVES, 'picture')[$number % count(Goods::SHELVES)], number: $number),
            ) + $stamps);
            $this->stage->inArabic(type: 'App\Models\Shop', id: $shop, words: ['name' => 'متجر ' . Goods::BRANDS[$brand] . " {$number} {$market->arabicName}"]);
            $this->stage->rows->add('seller_market_scopes', ['seller_id' => $seller, 'staff_id' => 0, 'country' => $market->code, 'seller_role_id' => null] + $stamps);
            $this->theirEmployees(seller: $seller, shop: $number, stamps: $stamps);
            $this->stage->sellers[] = ['id' => $seller, 'shop' => $shop, 'commission' => (float) $commission];
        }
    }

    /** @param array<string, string> $stamps */
    private function theirEmployees(int $seller, int $shop, array $stamps): void
    {
        foreach (array_keys(self::SHOP_ROLES) as $place => $role) {
            $id = $this->stage->rows->add('seller_roles', ['seller_id' => $seller, 'name' => $role, 'permissions' => json_encode(self::SHOP_ROLES[$role]), 'status' => 'active', 'created_by' => $seller] + $stamps);
            $this->stage->rows->add('seller_staff', [
                'seller_id' => $seller, 'seller_role_id' => $id, 'name' => "{$role} of shop {$shop}", 'email' => $this->stage->mail("shop{$shop}staff" . ($place + 1)), 'password' => $this->stage->passwordHash, 'status' => 'active', 'phone' => null,
            ] + $stamps);
        }
    }

    /** The first shops of the market before this one sell here too: their account is one, and what they earn in the two markets is kept apart. */
    private function sellersFromTheMarketBefore(): void
    {
        $codes = MarketProfile::codes();
        $before = $codes[(array_search($this->stage->market->code, $codes, true) + count($codes) - 1) % count($codes)];

        for ($number = 1; $number <= self::SELLERS_ABROAD; $number++) {
            $seller = DB::table('sellers')->where('email', PlatformWorld::mailOf("seller{$number}." . strtolower($before)))->first(['id', 'sales_commission_percentage']);

            if ($seller !== null) {
                $this->stage->rows->add('seller_market_scopes', ['seller_id' => $seller->id, 'staff_id' => 0, 'country' => $this->stage->market->code, 'seller_role_id' => null] + MarketStage::at($this->stage->now));
                $this->stage->sellers[] = ['id' => (int) $seller->id, 'shop' => (int) DB::table('shops')->where('seller_id', $seller->id)->value('id'), 'commission' => (float) $seller->sales_commission_percentage];
            }
        }
    }

    private function customers(): void
    {
        $dice = $this->stage->dice('customers');
        $market = $this->stage->market;

        for ($number = 1; $number <= $this->stage->size->customers(); $number++) {
            [$first, $firstInArabic, $family, $familyInArabic] = $this->name($dice);
            $inArabic = $dice->happens(50);
            $name = $inArabic ? [$firstInArabic, $familyInArabic] : [$first, $family];
            $since = $this->stage->daysAgo($this->stage->size->days() + $dice->between(0, 300), $dice);
            $phone = $this->stage->mobile(self::LINES['customer'] + $number);
            $mail = $this->stage->mail("customer{$number}");
            $place = $market->address($number);
            $isActive = !$dice->happens(3);
            $customer = $this->stage->rows->idFor('users');
            $address = $this->stage->rows->add('shipping_addresses', [
                'customer_id' => (string) $customer, 'is_guest' => 0, 'contact_person_name' => implode(' ', $name), 'email' => $mail, 'address_type' => $dice->oneOf(['home', 'office', 'others']), 'address' => $place['address'],
                'city' => $inArabic ? $place['city_in_arabic'] : $place['city'], 'zip' => $place['zip'], 'phone' => $phone, 'country' => $market->countryOfAnAddress(), 'is_billing' => 0, 'latitude' => '', 'longitude' => '',
            ] + MarketStage::at($since));
            $this->stage->customers[] = ['id' => $customer, 'address' => $address, 'name' => implode(' ', $name), 'phone' => $phone, 'mail' => $mail, 'place' => $place, 'since' => $since, 'row' => [
                'id' => $customer, 'f_name' => $name[0], 'l_name' => $name[1], 'name' => implode(' ', $name), 'phone' => $phone, 'email' => $mail, 'password' => $this->stage->passwordHash, 'image' => 'def.png', 'country' => $market->name, 'country_code' => '+' . $market->diallingCode,
                'city' => $place['city'], 'street_address' => $place['address'], 'zip' => $place['zip'], 'is_active' => (int) $isActive, 'is_phone_verified' => 1, 'is_email_verified' => (int) $dice->happens(60), 'app_language' => $inArabic ? LanguageOfAFolder::ofTheShopsArabic() : 'en',
                'referral_code' => strtoupper("{$market->code}T{$number}"), 'login_medium' => null,
            ] + MarketStage::at($since)];
        }
    }

    private function couriers(): void
    {
        for ($number = 1; $number <= 3; $number++) {
            $this->stage->couriers[] = $this->stage->rows->add('delivery_men', [
                'seller_id' => 0, 'f_name' => 'Courier', 'l_name' => "Test {$number}", 'address' => $this->stage->market->address($number)['address'], 'country_code' => '+' . $this->stage->market->diallingCode,
                'phone' => substr($this->stage->mobile(self::LINES['courier'] + $number), strlen($this->stage->market->diallingCode) + 1), 'full_phone' => $this->stage->mobile(self::LINES['courier'] + $number), 'email' => $this->stage->mail("courier{$number}"),
                'identity_number' => "TEST-{$number}", 'identity_type' => 'nid', 'image' => '', 'password' => $this->stage->passwordHash, 'is_active' => 1,
            ] + MarketStage::at($this->stage->now->subDays(200)));
        }
    }

    private function employees(): void
    {
        $dice = $this->stage->dice('employees');
        $roles = DB::table('admin_roles')->whereIn('name', array_keys(PlatformWorld::STAFF_ROLES))->pluck('id', 'name')->all();

        for ($number = 1; $number <= $this->stage->size->staff(); $number++) {
            $role = array_keys(PlatformWorld::STAFF_ROLES)[($number - 1) % count(PlatformWorld::STAFF_ROLES)];
            [$first, , $family] = $this->name($dice);
            $stamps = MarketStage::at($this->stage->daysAgo($dice->between(20, 400), $dice));
            $admin = $this->stage->rows->add('admins', [
                'name' => "{$first} {$family}", 'f_name' => $first, 'l_name' => $family, 'email' => $this->stage->mail("staff{$number}"), 'admin_role_id' => $roles[$role], 'password' => $this->stage->passwordHash,
                'phone' => $this->stage->mobile(self::LINES['staff'] + $number), 'image' => 'def.png', 'status' => $number % 10 === 0 ? 0 : 1,
            ] + $stamps);
            $this->stage->rows->add('admin_country_scopes', ['admin_id' => $admin, 'country' => $this->stage->market->code, 'granted_by' => 1, 'expires_at' => null, 'admin_role_id' => null] + $stamps);
        }
    }

    /** @return array{string, string, string, string} */
    private function name(Dice $dice): array
    {
        $first = $dice->oneOf(array_keys(Goods::FIRST_NAMES));
        $family = $dice->oneOf(array_keys(Goods::FAMILY_NAMES));

        return [$first, Goods::FIRST_NAMES[$first], $family, Goods::FAMILY_NAMES[$family]];
    }
}
