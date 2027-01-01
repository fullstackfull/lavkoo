<?php

namespace Tests\Feature\Odoo\Engine;

use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\Admin;
use App\Models\SalesChannelAccount;
use App\Models\SalesChannelApiLog;
use App\Services\Accounting\Odoo\OdooClient;
use App\Services\Odoo\Engine\Connections;
use App\Services\SalesChannels\ChannelAccountService;
use App\Services\SalesChannels\Exceptions\ChannelUnavailableException;
use App\Services\SalesChannels\Support\ChannelOperations;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\Odoo\OdooInMemory;
use Tests\Support\Odoo\OpensOdooScopes;

/** The approval that every write of the engine asks for is given by a person, on the page of the connection, and by nobody without the right. */
class WhoLetsTheShopWriteTest extends AdminPagesTestCase
{
    use BuildsOdooWorld;
    use OpensOdooScopes;

    /** The two employees every test of these pages has: one whose role holds the costs and the accounting, and one whose role holds the channels alone. */
    private const ACCOUNTANT = 5;

    private const OF_THE_CHANNELS = 4;

    private const KEY = 'a-key-nobody-may-see';

    private OdooInMemory $odoo;

    private SalesChannelAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooSchema();
        $this->buildOdooEngine();
        config(['sales_channels.external_writes_enabled' => false]);
        $this->odoo = (new OdooInMemory(self::ODOO_HOST))->listen();
        $this->account = app(Connections::class)->add('Shops', ['base_url' => self::ODOO_HOST], self::KEY, adminId: 1);
    }

    protected function middlewareToDisable(): array
    {
        return array_values(array_diff(parent::middlewareToDisable(), [ModulePermissionMiddleware::class]));
    }

    private function press(int $admin, string $page, array $says = []): void
    {
        $this->forgetToasts();
        $this->actingAs(Admin::query()->findOrFail($admin), 'admin')->from(route('admin.accounting.odoo.shops.connections.show', $this->account->id))
            ->post(route('admin.accounting.odoo.shops.connections.' . $page, $this->account->id), $says)->assertSessionHasNoErrors();
    }

    private function approval(): ?array
    {
        return $this->account->refresh()->capability_approvals[ChannelOperations::SCOPE_ODOO_BUSINESS] ?? null;
    }

    private function whyItIsNotWritten(): ?string
    {
        try {
            app(OdooClient::class)->change($this->account->refresh(), 'res.partner', 'create', [], ['name' => 'Customer', 'company_id' => 1]);
        } catch (ChannelUnavailableException $refused) {
            return $refused->reason;
        }

        return null;
    }

    public function test_a_person_with_the_right_gives_it_after_a_look_and_takes_it_back(): void
    {
        $yes = ['may_write' => 1, 'reason' => 'The accountant agreed'];
        $this->press(self::ACCOUNTANT, 'writes', $yes);
        $this->assertNull($this->approval(), 'nobody has looked at the server yet');
        $this->assertToastContains(translate('odoo_it_did_not_happen'));

        $this->press(self::ACCOUNTANT, 'look');
        $this->assertSame(ChannelUnavailableException::WRITES_OFF_ACCOUNT, $this->whyItIsNotWritten());
        $this->press(self::OF_THE_CHANNELS, 'writes', $yes);
        $this->assertNull($this->approval(), 'an employee without the right gives nothing');
        $this->assertSame(0, $this->odoo->countCalls('create'));

        $this->press(self::ACCOUNTANT, 'writes', $yes);
        $this->assertSame([self::ACCOUNTANT, 'The accountant agreed'], [$this->approval()['by'], $this->approval()['reason']]);
        $this->assertNull($this->whyItIsNotWritten());
        $this->assertSame(1, $this->odoo->countCalls('create'));

        $this->press(self::ACCOUNTANT, 'writes', ['may_write' => 0, 'reason' => 'We wait']);
        $this->assertNull($this->approval());
        $this->assertSame(ChannelUnavailableException::WRITES_OFF_ACCOUNT, $this->whyItIsNotWritten());
        $this->assertSame(1, $this->odoo->countCalls('create'));
    }

    public function test_the_key_of_the_connection_is_sent_to_its_odoo_and_stands_in_no_log(): void
    {
        $this->press(self::ACCOUNTANT, 'look');
        $this->press(self::ACCOUNTANT, 'writes', ['may_write' => 1, 'reason' => 'The accountant agreed']);
        $this->odoo->nextWrites = ['refused'];
        foreach (['refused', 'made'] as $how) {
            app(OdooClient::class)->change($this->account->refresh(), 'res.partner', 'create', [], ['name' => 'A customer who is ' . $how, 'company_id' => 1]);
        }

        $this->assertNotEmpty(Http::recorded(static fn (Request $request): bool => str_contains(json_encode($request->headers()), self::KEY)), 'the key went out with the calls');
        $log = SalesChannelApiLog::query()->where('account_id', $this->account->id)->get();
        $this->assertContains('odoo.engine_write', $log->pluck('operation')->all());
        $this->assertStringNotContainsString(self::KEY, $log->toJson());
        $this->assertStringNotContainsString('A customer who is', $log->toJson());
        $this->assertStringNotContainsString(self::KEY, json_encode($this->account->getAttributes()), 'it is kept sealed');
    }

    public function test_it_is_an_approval_like_the_others_and_no_sales_channel_is_offered_it(): void
    {
        $this->assertContains(ChannelOperations::SCOPE_ODOO_BUSINESS, ChannelAccountService::EXTRA_SCOPES);
        $this->actingAs(Admin::query()->findOrFail(1), 'admin')->get(route('admin.sales-channels.accounts.show', $this->noonAccount()->id))->assertOk()
            ->assertSee(translate('approval_scope_accounting_posting'))->assertDontSee(translate('approval_scope_odoo_business'));
    }
}
