<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

use App\Http\Controllers\InstallController;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\StorefrontPermissionService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use RuntimeException;

/** What the platform has before it has a market: its currencies, settings, people of the head office, shelves, brands and the stand-in it is paid through. */
final class PlatformWorld
{
    public const PAYOUT_METHOD = 'Test bank account';

    public const MASTER = 'owner';

    /**
     * The head office: who can do what, by the first part of their address. The steps that open a market are shared out on purpose, because the panel refuses the
     * approver of a text or a tax who wrote it, and a second person has to agree to a switch.
     */
    private const HEAD_OFFICE = [
        'markets' => ['name' => 'Market manager', 'modules' => ['dashboard', 'business_settings', 'reports', StorefrontPermissionService::LIFECYCLE]],
        'markets2' => ['name' => 'Second market manager', 'modules' => ['dashboard', 'business_settings', 'reports', StorefrontPermissionService::LIFECYCLE, StorefrontPermissionService::DEFAULT_STOREFRONT]],
        'legal' => ['name' => 'Legal writer', 'modules' => ['dashboard', 'business_settings', StorefrontPermissionService::LEGAL_WRITE]],
        'approver' => ['name' => 'Legal approver', 'modules' => ['dashboard', 'business_settings', StorefrontPermissionService::LEGAL_APPROVE]],
        'designer' => ['name' => 'Designer', 'modules' => ['dashboard', 'themes_and_addons', 'marketing']],
    ];

    /** @var array<string, list<string>> the roles of the employees of a market */
    public const STAFF_ROLES = [
        'Country manager' => ['dashboard', 'pos', 'catalog', 'orders', 'marketing', 'people', 'reports', 'marketplace'],
        'Order desk' => ['dashboard', 'orders'],
        'Catalogue' => ['dashboard', 'catalog'],
        'Marketing' => ['dashboard', 'marketing'],
        'Customer support' => ['dashboard', 'people', 'orders'],
        'Finance' => ['dashboard', 'reports', 'operational_costs'],
        'Cashier' => ['pos'],
        'Seller care' => ['dashboard', 'marketplace'],
    ];

    /** The money of the shop's own country is written first: it is the platform's own, and every other market keeps its amounts in its own. */
    private const CURRENCIES = ['SAR' => 'Saudi Riyal', 'USD' => 'US Dollar', 'AED' => 'UAE Dirham', 'KWD' => 'Kuwaiti Dinar', 'QAR' => 'Qatari Riyal', 'BHD' => 'Bahraini Dinar', 'OMR' => 'Omani Rial'];

    /** The money of a home that is no market the platform ships with. */
    private const OF_ANOTHER_HOME = ['IQD' => 'Iraqi Dinar', 'SYP' => 'Syrian Pound', 'EUR' => 'Euro'];

    /** @param int $decimals how many the money of its markets counts in */
    public function __construct(private readonly Rows $rows, private readonly string $password, private readonly string $now, private readonly int $decimals)
    {
        if (strlen($password) < 8) {
            throw new RuntimeException('Refused: the accounts of the test world need a password of at least eight characters in LAVKOO_TEST_WORLD_PASSWORD.');
        }
    }

    public static function mailOf(string $who): string
    {
        return "{$who}@world.test";
    }

    public function isBuilt(): bool
    {
        return DB::table('admins')->where('email', self::mailOf(self::MASTER))->exists();
    }

    public function build(): void
    {
        $this->currencies();
        $this->settings();
        $this->headOffice();
        $this->platformTax();
        $this->shelves();
        $this->payments();
        $this->rows->writeAll();
        $this->tokens();
        Artisan::call('cache:clear');
    }

    private function currencies(): void
    {
        $home = HomeCountry::currency();
        $there = DB::table('currencies')->pluck('code')->all();

        foreach (array_diff_key([$home => (self::CURRENCIES + self::OF_ANOTHER_HOME)[$home]] + self::CURRENCIES, array_flip($there)) as $code => $name) {
            DB::table('currencies')->insert(['name' => $name, 'symbol' => $code, 'code' => $code, 'exchange_rate' => '1', 'status' => 1] + $this->stamps());
        }
        DB::table('currencies')->where('code', $home)->update(['exchange_rate' => '1', 'status' => 1]);
    }

    /** @return list<array<string, mixed>> the languages the shop has, and its own Arabic where the first dump of a shop knows English alone */
    private function languages(): array
    {
        $there = json_decode((string) DB::table('business_settings')->where('type', 'language')->value('value'), true) ?: [];
        $hasArabic = array_filter($there, static fn (array $language): bool => LanguageOfAFolder::isArabic($language['code'])) !== [];

        return $hasArabic ? $there : [...$there, ['id' => (string) (count($there) + 1), 'name' => 'Arabic', 'direction' => 'rtl', 'code' => LanguageOfAFolder::ofTheShopsArabic(), 'status' => 1, 'default' => false]];
    }

    /** What the platform is set to. Written at every build, so that a setting added here reaches a world that already stands. */
    public function settings(): void
    {
        $settings = [
            'mail_config' => ['status' => 1, 'name' => 'LAVKOO test world', 'host' => config('test_world.mail.host'), 'driver' => 'SMTP', 'port' => config('test_world.mail.port'), 'username' => 'world', 'email_id' => 'shop@world.test', 'encryption' => null, 'password' => 'none'],
            'digital_payment' => ['status' => 1], 'offline_payment' => ['status' => 1], 'cash_on_delivery' => ['status' => 1],
            'digital_product' => 1, 'loyalty_point_for_each_order' => 1, 'loyalty_point_each_order_status' => 1, 'sales_commission' => 10, 'new_product_approval' => 0, 'product_wise_shipping_cost_approval' => 0, 'seller_pos' => 1,
            'add_funds_to_wallet' => 1, 'minimum_add_fund_amount' => 1, 'maximum_add_fund_amount' => 100000, 'wallet_add_refund' => 1, 'guest_checkout' => 1, 'refund_day_limit' => 14, 'blog_feature_active_status' => 0, 'theme_builder_status' => 1,
            'storage_connection_type' => 'public', 'pagination_limit' => 25, 'pnc_language' => ['en', LanguageOfAFolder::ofTheShopsArabic()], 'language' => $this->languages(),
            'system_default_currency' => DB::table('currencies')->where('code', HomeCountry::currency())->value('id'),
            // Everybody who works in the world comes from one address, and the platform counts the sign-ins of an address.
            'auth_attempts_per_minute' => 300,
            'push_notification_key' => $this->pushAccount(),
            // A market that counts in thousandths may not open while the platform shows less; a shop without one goes on with the number it was installed with.
            'decimal_point_settings' => max($this->decimals, (int) DB::table('business_settings')->where('type', 'decimal_point_settings')->value('value')),
        ];

        foreach ($settings as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => is_array($value) ? json_encode($value) : (string) $value] + $this->stamps());
        }
        foreach (['login_options' => ['manual_login' => 1, 'otp_login' => 0, 'social_login' => 0], 'social_media_for_login' => ['google' => 0, 'facebook' => 0, 'apple' => 0], 'email_verification' => 0, 'phone_verification' => 0] as $key => $value) {
            DB::table('login_setups')->updateOrInsert(['key' => $key], ['value' => is_array($value) ? json_encode($value) : (string) $value] + $this->stamps());
        }
        $this->providers();
        $this->wordsOfTheMessages();
        DB::table('shipping_types')->updateOrInsert(['seller_id' => 0], ['shipping_type' => 'order_wise'] + $this->stamps());
    }

    /** The letters and the notices of a new installation, written by its own installer. Without them no order tells anybody anything. */
    private function wordsOfTheMessages(): void
    {
        $installer = app(InstallController::class);
        $installer::notification_message_import();
        foreach (['admin', 'customer', 'vendor', 'delivery-man'] as $reader) {
            $installer->getEmailTemplateDataForUpdate($reader);
        }
    }

    /** An account for the stand-in of the push service. Its key is made here and opens nothing. */
    private function pushAccount(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $written);

        return ['type' => 'service_account', 'project_id' => 'lavkoo-test-world', 'private_key_id' => 'test', 'private_key' => $written, 'client_email' => 'push@lavkoo-test-world.test', 'client_id' => '1', 'token_uri' => 'https://oauth2.googleapis.com/token'];
    }

    /** The apps are signed in with tokens of the platform's own, which need a pair of keys and a client. */
    private function tokens(): void
    {
        if (!is_file(Passport::keyPath('oauth-private.key'))) {
            Artisan::call('passport:keys');
        }
        Artisan::call('passport:client', ['--personal' => true, '--name' => 'Test world', '--no-interaction' => true]);
    }

    private function headOffice(): void
    {
        $this->rows->add('admin_roles', ['name' => 'Master Admin', 'module_access' => null, 'status' => 1] + $this->stamps());
        $this->admin(who: self::MASTER, name: 'Owner', role: 1);

        foreach (self::HEAD_OFFICE as $who => $person) {
            $role = $this->rows->add('admin_roles', ['name' => $person['name'], 'module_access' => json_encode($person['modules']), 'status' => 1] + $this->stamps());
            $this->admin(who: $who, name: $person['name'], role: $role);
        }
        foreach (self::STAFF_ROLES as $name => $modules) {
            $this->rows->add('admin_roles', ['name' => $name, 'module_access' => json_encode($modules), 'status' => 1] + $this->stamps());
        }
        $this->rows->add('shops', self::shop(sellerId: 0, authorType: 'admin', name: 'LAVKOO', slug: 'lavkoo', address: 'Invented building 1, Example Street', contact: '', picture: Pictures::nameOf(scene: 'premium', number: 0)) + $this->stamps());
    }

    /** @return array<string, mixed> */
    public static function shop(int $sellerId, string $authorType, string $name, string $slug, string $address, ?string $contact, string $picture): array
    {
        return ['seller_id' => $sellerId, 'author_type' => $authorType, 'name' => $name, 'slug' => $slug, 'address' => $address, 'contact' => $contact, 'image' => $picture, 'banner' => $picture, 'bottom_banner' => $picture, 'offer_banner' => $picture];
    }

    private function admin(string $who, string $name, int $role): void
    {
        $this->rows->add('admins', ['name' => $name, 'f_name' => $name, 'l_name' => 'Test', 'email' => self::mailOf($who), 'admin_role_id' => $role, 'password' => $this->hash(), 'phone' => null, 'image' => 'def.png', 'status' => 1] + $this->stamps());
    }

    /** The tax of the market the platform started in is the platform's own. */
    private function platformTax(): void
    {
        $tax = $this->rows->add('taxes', ['name' => 'VAT', 'tax_rate' => MarketProfile::of(HomeCountry::code())->taxPercent, 'country_code' => null, 'is_default' => 1, 'is_active' => 1] + $this->stamps());
        $this->rows->add('system_tax_setups', ['tax_type' => 'order_wise', 'country_code' => null, 'tax_payer' => 'vendor', 'tax_ids' => json_encode([(string) $tax]), 'is_default' => 1, 'is_active' => 1, 'is_included' => 0] + $this->stamps());
    }

    private function shelves(): void
    {
        foreach (['Size' => 'المقاس', 'Colour' => 'اللون'] as $name => $arabic) {
            $id = $this->rows->add('attributes', ['name' => $name] + $this->stamps());
            $this->inArabic(type: 'App\Models\Attribute', id: $id, words: ['name' => $arabic]);
        }

        $order = 0;
        foreach (Goods::SHELVES as $slug => $shelf) {
            $picture = Pictures::nameOf(scene: $shelf['picture'], number: 0);
            $id = $this->category(name: $shelf['en'], arabic: $shelf['ar'], slug: $slug, parent: 0, position: 0, picture: $picture, priority: ++$order);
            foreach ($shelf['goods'] as $place => [$name, $arabic]) {
                $this->category(name: $name, arabic: $arabic, slug: $slug . '-' . Str::slug($name), parent: $id, position: 1, picture: Pictures::nameOf(scene: $shelf['picture'], number: $place), priority: $place);
            }
        }

        $scenes = array_column(Goods::SHELVES, 'picture');
        foreach (array_keys(Goods::BRANDS) as $number => $brand) {
            $id = $this->rows->add('brands', ['name' => $brand, 'slug' => Str::slug($brand), 'status' => 1, 'image' => Pictures::nameOf(scene: $scenes[$number % count($scenes)], number: $number), 'image_alt_text' => $brand] + $this->stamps());
            $this->inArabic(type: 'App\Models\Brand', id: $id, words: ['name' => Goods::BRANDS[$brand]]);
        }

        foreach (Goods::COLOURS as $name => $code) {
            DB::table('colors')->updateOrInsert(['code' => $code], ['name' => $name] + $this->stamps());
        }
    }

    private function category(string $name, string $arabic, string $slug, int $parent, int $position, string $picture, int $priority): int
    {
        $id = $this->rows->add('categories', ['name' => $name, 'slug' => $slug, 'parent_id' => $parent, 'position' => $position, 'status' => 1, 'icon' => $picture, 'home_status' => $position === 0 ? 1 : 0, 'priority' => $priority] + $this->stamps());
        $this->inArabic(type: 'App\Models\Category', id: $id, words: ['name' => $arabic]);

        return $id;
    }

    /** @param array<string, string> $words */
    private function inArabic(string $type, int $id, array $words): void
    {
        foreach ($words as $key => $value) {
            $this->rows->add('translations', ['translationable_type' => $type, 'translationable_id' => $id, 'locale' => LanguageOfAFolder::ofTheShopsArabic(), 'key' => $key, 'value' => $value]);
        }
    }

    /** The one online payment of the world is the stand-in that answers on this machine; its key is made by the world and read from the environment. */
    private function payments(): void
    {
        $this->rows->add('offline_payment_methods', [
            'method_name' => 'Test bank transfer', 'method_fields' => json_encode([['input_name' => 'bank_name', 'input_data' => 'Invented Bank']]),
            'method_informations' => json_encode([['customer_input' => 'reference_number', 'customer_placeholder' => 'Reference number', 'is_required' => 1]]), 'status' => 1,
        ] + $this->stamps());
        $this->rows->add('withdrawal_methods', ['method_name' => self::PAYOUT_METHOD, 'method_fields' => json_encode([['input_type' => 'string', 'input_name' => 'account_name', 'placeholder' => 'Account name', 'is_required' => 1]]), 'is_default' => 1, 'is_active' => 1, 'vendor_status' => 1] + $this->stamps());
    }

    /** The card provider and the sender of texts of this world, whose addresses are its own. */
    private function providers(): void
    {
        $answersAt = (string) config('test_world.payments.address');

        if ($answersAt !== '') {
            $values = json_encode(['gateway' => 'paytabs', 'mode' => 'test', 'status' => 1, 'profile_id' => '70518', 'server_key' => (string) config('test_world.payments.key'), 'base_url' => $answersAt]);
            DB::table('addon_settings')->updateOrInsert(['key_name' => 'paytabs', 'settings_type' => 'payment_config'], [
                'id' => (string) Str::uuid(), 'live_values' => json_encode(['gateway' => 'paytabs', 'mode' => 'live', 'status' => 0]), 'test_values' => $values, 'mode' => 'test', 'is_active' => 1,
                'additional_data' => json_encode(['gateway_title' => 'Card payment (test)', 'gateway_image' => '']),
            ] + $this->stamps());
        }

        DB::table('addon_settings')->updateOrInsert(['key_name' => 'twilio', 'settings_type' => 'sms_config'], [
            'id' => (string) Str::uuid(), 'live_values' => $sms = json_encode(['gateway' => 'twilio', 'mode' => 'live', 'status' => 1, 'sid' => 'TEST', 'messaging_service_sid' => 'TEST', 'token' => 'TEST', 'from' => 'LAVKOO', 'otp_template' => 'Your test code is #OTP#']),
            'test_values' => $sms, 'mode' => 'live', 'is_active' => 1, 'additional_data' => null,
        ] + $this->stamps());
    }

    private function hash(): string
    {
        static $hashes = [];

        return $hashes[$this->password] ??= Hash::make($this->password);
    }

    /** @return array{created_at: string, updated_at: string} */
    private function stamps(): array
    {
        return ['created_at' => $this->now, 'updated_at' => $this->now];
    }
}
