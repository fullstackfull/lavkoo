<?php

namespace Tests\Feature\PaymentEngine\Gateways;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Models\PaymentGatewayAccount;
use App\Services\AuditLogger;
use App\Services\Payments\GatewayAccountSecrets;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** The page of the accounts asks, for each gateway, for what that gateway is called with, and shows nothing of what it already holds. */
class AnAccountIsAskedForTheKeysOfItsOwnGatewayTest extends TestCase
{
    use BuildsCompanyGatewayAccounts;
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    private const PAGE = '/admin/third-party/payment-method/accounts';

    private const STAFF = 71;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->runStaffScopeMigration();
        $this->installTheCompanyAndAccountTables();
        $this->installTheCurrencies();
        AuditLogger::forget();
        DB::table('admin_roles')->insert(['id' => 70, 'name' => 'Third-party setup', 'module_access' => json_encode(['3rd_party_setup']), 'status' => 1]);
        DB::table('admins')->insert(['id' => self::STAFF, 'name' => 'A hand', 'email' => 'hand@example.test', 'admin_role_id' => 70]);
        $this->turnCompanyAccountsOn();
        config(['gcc.storefronts.payment_accounts.gateways' => [...$this->shippedGatewayList, ...array_keys(self::gateways())]]);
        $this->forgetWhatWasRemembered();
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->withoutMiddleware([AdminMiddleware::class, ActivationCheckMiddleware::class]);
    }

    protected function tearDown(): void
    {
        $this->dropTheCompanyAndAccountTables();
        Schema::dropIfExists('currencies');
        $this->restoreLanguageFiles();
        AuditLogger::forget();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function gateways(): array
    {
        $gateways = ['stripe', 'paypal', 'paystack', 'flutterwave', 'razor_pay', 'paytabs', 'ssl_commerz', 'bkash', 'paytm', 'liqpay', 'mercadopago', 'senang_pay'];

        return array_combine($gateways, array_map(static fn (string $gateway): array => [$gateway], $gateways));
    }

    #[DataProvider('gateways')]
    public function test_what_is_typed_on_the_page_is_what_the_gateway_is_called_with_and_is_never_shown_again(string $gateway): void
    {
        $company = $this->aCompanyIn('KW');
        $typed = [];
        foreach (GatewayAccountSecrets::fieldsOf($gateway) as $name) {
            $typed[$name] = "typed-{$name}-canary";
        }

        $this->signInAsStaff(adminId: self::STAFF)->post(self::PAGE, [
            'country' => 'KW', 'gateway' => $gateway, 'environment' => 'test', 'label' => 'New', 'secrets' => $typed,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $account = PaymentGatewayAccount::query()->sole();
        $this->assertSame((int) $company->id, (int) $account->legal_entity_id);
        foreach ($typed as $name => $value) {
            $this->assertSame($value, app(GatewayAccountSecrets::class)->read(account: $account, name: $name));
        }
        $this->assertStringNotContainsString('-canary', (string) $account->getRawOriginal('credentials'), 'nothing is stored as it was typed');
        $this->assertStringNotContainsString('-canary', (string) json_encode(DB::table('audit_logs')->get()));

        $this->forgetWhatWasRemembered();
        $page = (string) $this->signInAsStaff(adminId: self::STAFF)->get(self::PAGE)->assertOk()->getContent();
        $this->assertStringNotContainsString('-canary', $page);
        $this->assertEqualsCanonicalizing(
            [...array_keys($typed), GatewayAccountSecrets::WEBHOOK_SECRET],
            $this->fieldsShownIn($page, 'gateway-account-' . $account->id),
            'the file of the account asks for its own gateway\'s names and hides the rest',
        );
    }

    private function installTheCurrencies(): void
    {
        Schema::dropIfExists('currencies');
        Schema::create('currencies', static function (Blueprint $table): void {
            $table->id();
            $table->string('code', 8);
            $table->boolean('status')->default(true);
        });

        foreach (['USD' => true, 'SAR' => true, 'EGP' => false, 'AED' => true] as $code => $isActive) {
            DB::table('currencies')->insert(['code' => $code, 'status' => $isActive]);
        }
    }

    /** @return list<string> */
    private function fieldsShownIn(string $page, string $form): array
    {
        preg_match_all('/<div class="k-account__key ([^"]*)"[^>]*>(.*?)<input type="\w+"[^>]*id="' . preg_quote($form, '/') . '-([a-z_]+)"/s', $page, $fields, PREG_SET_ORDER);

        return array_values(array_map(
            static fn (array $field): string => $field[3],
            array_filter($fields, static fn (array $field): bool => !str_contains($field[1], 'd-none') && !str_contains($field[2], 'k-account__key')),
        ));
    }
}
