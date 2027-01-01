<?php

namespace Tests\Feature\PaymentEngine\Ziina;

use App\Http\Middleware\EnsureAdminStepUp;
use App\Http\Middleware\EnsureSecondApprover;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\NotificationAddress;
use App\Services\Payments\Ziina\ZiinaConnector;
use Tests\Support\Payments\OpensThePaymentPagesOnTheEngine;
use Tests\Support\Payments\SimulatedZiina;
use Tests\TestCase;

/** The page of the account shows where Ziina may write to and says what registering it does. No button of that page tells Ziina anything. */
final class TheAccountOfZiinaInThePanelTest extends TestCase
{
    use OpensThePaymentPagesOnTheEngine;

    private const PAGES = '/admin/payments/gateways';

    private const TOKEN = 'made-up-token';

    private const ADDRESS_OF_ANOTHER = 'https://another-program.example.invalid/hook';

    private SimulatedZiina $ziina;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopOnTheEngine(known: [app(ZiinaConnector::class)]);
        $this->ziina = SimulatedZiina::open();
        $this->ziina->account(token: self::TOKEN, webhookUrl: self::ADDRESS_OF_ANOTHER, secret: 'the secret of another program', namesItself: true);
        $this->signInAsStaff(adminId: self::LAYLA);
    }

    public function test_the_address_is_shown_with_what_registering_it_does_and_no_button_registers_it(): void
    {
        $keys = [ZiinaConnector::TOKEN => self::TOKEN, ZiinaConnector::WEBHOOK_SECRET => 'made-up-secret'];
        $this->send('/accounts', ['gateway' => ZiinaConnector::KEY, 'label' => 'Gulf', 'market' => 'AE', 'environment' => 'test', 'keys' => $keys]);
        $account = PaymentGatewayAccount::query()->sole();
        $address = app(NotificationAddress::class)->of(account: $account);
        $this->assertStringEndsWith("/api/payments/notifications/ziina/$account->webhook_path_token", $address);

        $this->send("/accounts/$account->id/check");
        $this->send("/accounts/$account->id", ['label' => 'Gulf two', 'keys' => [ZiinaConnector::WEBHOOK_SECRET => 'another-made-up-secret']]);
        $this->send("/accounts/$account->id/confirm");
        $this->send('/ziina/accounts', ['rows' => [$account->id => '1']]);
        $page = $this->get(self::PAGES . '/ziina?section=accounts')->assertOk()->getContent();

        $this->assertStringContainsString('data-k-copy="' . e($address) . '"', $page);
        foreach (['a_new_address_at_ziina_takes_the_place_of_the_one_the_account_has', 'nothing_here_registers_this_address_at_ziina'] as $said) {
            $this->assertStringContainsString(translate($said), $page);
        }
        $this->assertStringNotContainsString(self::TOKEN, $page);
        $this->assertStringNotContainsString('made-up-secret', $page);
        $this->assertSame([['GET', '/account']], array_values(array_unique(array_map(static fn (array $one): array => [$one['method'], $one['path']], $this->ziina->asked), SORT_REGULAR)), 'Ziina is asked who it is and nothing else.');
        $this->assertSame(self::ADDRESS_OF_ANOTHER, $this->ziina->webhookOf(self::TOKEN));
    }

    /** @param array<string, mixed> $form */
    private function send(string $address, array $form = []): void
    {
        $this->withoutMiddleware([EnsureAdminStepUp::class, EnsureSecondApprover::class])->post(self::PAGES . $address, $form)->assertSessionHasNoErrors()->assertRedirect();
    }
}
