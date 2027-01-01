<?php

namespace Tests\Unit\Architecture;

use App\Enums\Bnpl\Operation;
use App\Enums\Odoo\FinancialDecision;
use App\Enums\Odoo\OdooDomain;
use App\Enums\OperationalCosts\CostClass;
use App\Models\Profile\ProfileLedgerEntry;
use App\Models\VendorLedgerEntry;
use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Data\FinancialEventKind;
use App\Services\Odoo\Documents\Register\FinancialEventPage;
use App\Services\Odoo\Documents\Register\FinancialEventRegister;
use App\Services\Refund\GivenBack;
use LogicException;
use ReflectionClass;
use Tests\Support\MoneyPlacesOfTheShop;
use Tests\TestCase;

/**
 * Nothing in the shop moves money without a decision on what Odoo is told of it (`docs/odoo/financial-events.md`).
 *
 * A new table with an amount, a new word in a ledger or a new purpose of a payment fails here until its part declares what it is. The cure
 * is a line in the class of the part tagged `odoo.financial_events`, never a list in this test.
 */
class EveryMoneyMovementHasADecisionTest extends TestCase
{
    /** Fewer than these means the reading found nothing and the cases would pass by being empty. */
    private const AT_LEAST_TABLES = 110;

    private const AT_LEAST_WORDS = 14;

    public function test_every_table_with_an_amount_is_the_source_of_an_event_or_a_second_record_or_moves_nothing(): void
    {
        $register = app(FinancialEventRegister::class);
        $tables = $this->shop()->tables();
        $unanswered = array_filter($tables, fn (string $table): bool => !$this->isAnswered(register: $register, table: $table), ARRAY_FILTER_USE_KEY);

        $this->assertGreaterThan(self::AT_LEAST_TABLES, count($tables));
        $this->assertSame([], array_map(static fn (array $columns): string => implode(', ', $columns), $unanswered), 'These tables hold an amount and no part says what it is.');
    }

    public function test_every_word_of_a_ledger_has_its_event(): void
    {
        $words = app(FinancialEventRegister::class)->words();

        $this->assertEqualsCanonicalizing($this->constantsOf(class: VendorLedgerEntry::class, prefix: 'TYPE_'), array_keys($words['vendor_ledger_entries.type']));
        $this->assertEqualsCanonicalizing($this->constantsOf(class: ProfileLedgerEntry::class), array_keys($words['profile_ledger_entries.type']));
        $this->assertEqualsCanonicalizing($this->constantsOf(class: GivenBack::class), array_keys($words['what is given back']));
        $this->assertEqualsCanonicalizing(array_column(Operation::cases(), 'value'), array_keys($words['bnpl_attempt_operations.operation']));
        $this->assertEqualsCanonicalizing(array_column(CostClass::cases(), 'value'), array_keys($words['operational_cost_entries.cost_class']));
    }

    public function test_every_word_the_code_writes_into_a_balance_has_its_event(): void
    {
        $words = app(FinancialEventRegister::class)->words();
        $known = $words['wallet_transactions.transaction_type'] + $words['loyalty_point_transactions.transaction_type']
            + $words['delivery_man_transactions.transaction_type'] + $words['transactions.payment_for'];
        $written = $this->shop()->wordsOfMovements();

        $this->assertGreaterThanOrEqual(self::AT_LEAST_WORDS, count($written));
        $this->assertSame([], array_diff_key($written, $known), 'These words are written into a balance and no part says what they are.');
    }

    public function test_every_purpose_a_gateway_is_paid_for_has_its_event(): void
    {
        $this->assertEqualsCanonicalizing($this->shop()->purposesOfPayments(), array_keys(app(FinancialEventRegister::class)->words()['what a payment was for']));
    }

    public function test_every_event_says_why_and_names_a_table_that_exists_and_a_record_of_odoo_where_it_makes_one(): void
    {
        $tables = $this->shop()->everyTable();

        foreach (app(FinancialEventRegister::class)->kinds() as $code => $kind) {
            $this->assertNotSame('', trim($kind->why), "{$code} has no reason.");
            $this->assertContains($kind->source, $tables, "{$code} names a source that does not exist.");
            if (in_array($kind->decision, [FinancialDecision::CreatesADocument, FinancialDecision::TiesToADocument], true)) {
                $this->assertNotNull($kind->odooModel, "{$code} makes or ties a document and does not say which.");
            }
        }
    }

    public function test_the_register_does_not_contradict_itself(): void
    {
        $this->assertSame([], app(FinancialEventRegister::class)->contradictions());
    }

    public function test_the_page_is_what_the_code_says(): void
    {
        $this->assertStringEqualsFile(base_path(FinancialEventPage::PATH), app(FinancialEventPage::class)->text(), 'Run php artisan odoo:financial-events and commit the page.');
    }

    public function test_an_invented_table_and_an_invented_word_are_noticed(): void
    {
        $migration = "Schema::create('gift_cards', function (\$table) { \$table->id(); \$table->decimal('left_on_it', 24, 8); \$table->string('code'); });";
        $columns = MoneyPlacesOfTheShop::columnsIn(source: $migration)['gift_cards'];

        $this->assertTrue(MoneyPlacesOfTheShop::mayBeAnAmount(column: 'left_on_it', type: $columns['left_on_it']));
        $this->assertFalse(MoneyPlacesOfTheShop::mayBeAnAmount(column: 'code', type: $columns['code']));
        $this->assertTrue(MoneyPlacesOfTheShop::mayBeAnAmount(column: 'amount_minor', type: 'unsignedBigInteger'));
        $this->assertFalse($this->isAnswered(register: app(FinancialEventRegister::class), table: 'gift_cards'));

        $this->assertSame(['gift_card_sold'], MoneyPlacesOfTheShop::wordsIn(source: "\$writer->post(transactionType: 'gift_card_sold', amount: 5);"));
        $this->assertSame(['gift_card_used'], MoneyPlacesOfTheShop::wordsIn(source: "CustomerManager::create_wallet_transaction(\$row['customer'], \$amount, 'gift_card_used', 'reference');"));
    }

    public function test_a_part_that_declares_its_event_takes_the_place_of_what_was_proposed_and_two_parts_cannot_declare_one(): void
    {
        $proposed = $this->declaring(code: 'purchase.order', why: 'proposed');
        $declared = $this->declaring(code: 'purchase.order', why: 'said by the part');

        $this->assertSame('said by the part', (new FinancialEventRegister(declared: [$declared], proposed: $proposed))->kinds()['purchase.order']->why);

        $this->expectException(LogicException::class);
        new FinancialEventRegister(declared: [$declared, $proposed]);
    }

    private function shop(): MoneyPlacesOfTheShop
    {
        return new MoneyPlacesOfTheShop(root: base_path());
    }

    private function isAnswered(FinancialEventRegister $register, string $table): bool
    {
        return $register->kindsOfTable(table: $table) !== [] || $register->whyNothingMovesIn(table: $table) !== null;
    }

    /** @return list<string> the words a class names as public constants of its own */
    private function constantsOf(string $class, string $prefix = ''): array
    {
        $reflection = new ReflectionClass($class);
        $found = [];
        foreach ($reflection->getReflectionConstants() as $constant) {
            $isAWord = $constant->isPublic() && is_string($constant->getValue()) && $constant->getDeclaringClass()->getName() === $class;
            if ($isAWord && !in_array($constant->getName(), ['CREATED_AT', 'UPDATED_AT'], true) && str_starts_with($constant->getName(), $prefix)) {
                $found[] = $constant->getValue();
            }
        }

        return $found;
    }

    private function declaring(string $code, string $why): DeclaresFinancialEvents
    {
        return new class ($code, $why) implements DeclaresFinancialEvents {
            public function __construct(private readonly string $code, private readonly string $why)
            {
            }

            public function kinds(): array
            {
                return [new FinancialEventKind(code: $this->code, domain: OdooDomain::Purchasing, source: 'purchase_orders', decision: FinancialDecision::MatchedOnly, odooModel: null, why: $this->why)];
            }
        };
    }
}
