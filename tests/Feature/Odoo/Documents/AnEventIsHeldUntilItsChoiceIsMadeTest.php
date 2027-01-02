<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooEvent;
use App\Models\OdooDocument;
use App\Services\Odoo\Contracts\AsksAgain;
use App\Services\Odoo\Documents\Choices\ChoicesOfAScope;
use App\Services\Odoo\Documents\Choices\DocumentChoices;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Engine\TellingRun;
use Illuminate\Database\Eloquent\Builder;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsOdooDocuments;
use Tests\TestCase;

/** An event whose document waits for somebody to decide is held and not counted as told. Once it is decided, the document is made, once. */
class AnEventIsHeldUntilItsChoiceIsMadeTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsOdooDocuments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooDocuments();
        $this->buildAuditLogTable();
        $this->taxedAt('10');
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE);
    }

    public function test_the_invoice_is_made_once_as_soon_as_the_choice_is_saved(): void
    {
        $this->aSaleOf(seller: 8);

        $this->tell();

        $held = $this->heldEvents()->sole();
        $this->assertSame([DocumentWaits::SELLER_POLICY_NOT_SET, OpenChoices::nameOf(DocumentWaits::SELLER_POLICY_NOT_SET), 0], [$held->reason, $held->waits_for, $held->attempts]);
        $this->assertSame([], $this->sent());

        $choices = app(ChoicesOfAScope::class);
        $chosen = [OdooDomain::Invoicing->value . '.' . DocumentChoices::SELLER_SALES => DocumentChoices::PRINCIPAL];
        $this->assertTrue($choices->save(scope: $this->scope, chosen: $chosen, version: $choices->version(scope: $this->scope)));
        app(TellingRun::class)->run();
        app(TellingRun::class)->run();

        $this->assertSame(OdooEvent::TOLD, $held->refresh()->state);
        $this->assertSame([DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE], $this->sent());
        $this->assertMoney('110', $this->theOnly('account.move')['amount_total']);
    }

    public function test_an_invoice_that_waits_for_its_issuer_goes_out_once_the_page_names_it(): void
    {
        $this->setting(OdooDomain::Invoicing, 'issuer', null);
        $this->aSaleOf(seller: null);
        $this->tell();
        $held = $this->heldEvents()->sole();
        $this->assertSame([OpenChoices::nameOf(DocumentWaits::NO_ISSUER), []], [$held->waits_for, $this->sent()]);

        $choices = app(ChoicesOfAScope::class);
        $this->assertTrue($choices->save(scope: $this->scope, chosen: ['invoicing.issuer' => 'odoo'], version: $choices->version(scope: $this->scope)));
        app(TellingRun::class)->run();

        $this->assertSame([DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE], $this->sent());
    }

    public function test_asked_for_ten_times_one_event_waits(): void
    {
        $this->aSaleOf(seller: 8);

        foreach (range(1, 10) as $time) {
            $this->tell();
        }

        $this->assertSame(1, $this->heldEvents()->count());
        $this->assertSame(0, OdooEvent::query()->whereIn('state', [OdooEvent::WAITING, OdooEvent::NEEDS_PERSON, OdooEvent::FAILED])->count());
        $this->assertSame(1, OdooDocument::query()->count());
    }

    public function test_a_choice_made_for_another_scope_or_about_something_else_wakes_nothing(): void
    {
        $this->aSaleOf(seller: 8);
        $this->tell();
        $elsewhere = $this->openOdooScope(account: $this->account, companyId: 2, country: 'AE', legalEntityId: 2);
        $asks = app(AsksAgain::class);
        $name = OpenChoices::nameOf(DocumentWaits::SELLER_POLICY_NOT_SET);

        $this->assertSame([0, 0, 1], [$asks->choiceWasMade($name, $elsewhere), $asks->choiceWasMade(OpenChoices::nameOf(DocumentWaits::NO_JOURNAL), $this->scope), $asks->choiceWasMade($name, $this->scope)]);
    }

    public function test_a_payment_that_waits_does_not_keep_the_other_payment_of_the_order_back(): void
    {
        $this->open(DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT);
        $this->paidThrough(payment: 'pay-1', covered: [100 => '60'], way: 'a_new_gateway');
        $this->paidThrough(payment: 'pay-2', covered: [100 => '50']);
        $this->aSaleOf(seller: null, as: ['payment_method' => 'myfatoorah']);

        $this->tell();

        $this->assertSame(['50'], $this->amountsPaid());
        $this->assertSame([DocumentWaits::NO_JOURNAL], $this->heldEvents()->pluck('reason')->unique()->all());
        $this->assertSame([OdooDomain::Payments->value], $this->heldEvents()->toBase()->distinct()->pluck('domain')->all());

        // Set somewhere that tells nobody: it is found after a day.
        $this->setting(OdooDomain::Payments, 'journal.a_new_gateway', 26);
        app(TellingRun::class)->run();
        $this->assertSame(['50'], $this->amountsPaid());
        $this->travel(25)->hours();
        app(TellingRun::class)->run();

        $this->assertSame(['50', '60'], $this->amountsPaid());
        $this->assertSame(0, $this->heldEvents()->count());
    }

    public function test_what_nobody_has_to_decide_holds_no_event(): void
    {
        $this->open(DocumentWrites::CREATE_PAYMENT);
        $this->aSaleOf(seller: null, as: ['payment_method' => 'offline_payment']);

        $this->tell();

        $this->assertNotNull(OdooDocument::query()->where('state', 'waiting')->sole()->reason);
        $this->assertSame([OdooEvent::TOLD], OdooEvent::query()->distinct()->pluck('state')->all());
    }

    /** @param array<string, mixed> $as */
    private function aSaleOf(?int $seller, array $as = []): void
    {
        $this->sold(
            lines: [['price' => 100, 'tax' => 10, 'seller_id' => $seller ?? 1]],
            as: $as + ['order_amount' => 110, 'total_tax_amount' => 10] + ($seller === null ? [] : ['seller_is' => 'seller', 'seller_id' => $seller]),
        );
    }

    /** @return Builder<OdooEvent> */
    private function heldEvents(): Builder
    {
        return OdooEvent::query()->where('state', OdooEvent::HELD);
    }

    /** @return list<string> */
    private function amountsPaid(): array
    {
        $amounts = array_map(static fn (array $payment): string => (string) (float) $payment['amount'], array_values($this->odoo->records['account.payment'] ?? []));
        sort($amounts);

        return $amounts;
    }
}
