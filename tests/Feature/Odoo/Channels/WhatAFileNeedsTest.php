<?php

namespace Tests\Feature\Odoo\Channels;

use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\Statements\StatementTemplates;
use PHPUnit\Framework\Attributes\DataProvider;

/** A person can show a channel what the file must hold, and a file of another shape is refused by the name of what it lacks. */
class WhatAFileNeedsTest extends SettlementTestCase
{
    public static function templates(): array
    {
        return array_map(static fn (string $key): array => [$key], array_combine($keys = array_keys((new StatementTemplates())->all()), $keys));
    }

    #[DataProvider('templates')]
    public function test_the_page_names_every_needed_column_and_its_example_is_read_as_it_is(string $key): void
    {
        $source = $this->source(['template' => $key, 'name' => $key]);
        $page = $this->get(route('admin.accounting.odoo.settlements.needs', $source->id))->assertOk();
        $template = app(StatementTemplates::class)->of($key);
        foreach (array_merge(...$template->needs) as $field) {
            $page->assertSee($template->columns[$field][0]);
        }

        $example = $this->get(route('admin.accounting.odoo.settlements.example', $source->id))->assertOk()->assertDownload()->streamedContent();
        $read = $this->read($source, $example);
        $this->assertSame([[], [], []], [$read->refusals, $read->unused, $read->unknown]);
        $kinds = array_map(static fn ($movement): ?MovementKind => $movement->kind, $read->statements[0]->movements);
        $this->assertNotContains(null, $kinds);
        $this->assertCount(2, $kinds);
    }

    public static function otherShapes(): array
    {
        return [
            'the orders of Amazon' => ['amazon_settlement_v2', "order-id,purchase-date,sku,currency,amount\n1,2027-01-04,A,SAR,100\n", ['amount_type', 'amount_description']],
            'the payments of Trendyol without what each is' => ['trendyol_account', "Order Number,Date,Credit\n1,2027-01-04,100\n", ['transaction_type']],
            'the orders of noon' => ['noon_statement_detail', "order_nr,offer_price,currency_code\n1,100,SAR\n", ['total_payment']],
            'a gateway that does not say its fee' => ['gateway_statement', "Settlement No,Date,Order ID,Gross,Charges\n1,2027-01-04,1,100,3\n", ['net', 'fee']],
            'a carrier that says the cash alone' => ['carrier_statement', "Statement No,AWB,COD Amount\n1,2,100\n", ['delivery_fee']],
            'a list of products' => ['any_marketplace', "sku,title,stock\nA,Cream,4\n", ['transaction_type', 'net']],
        ];
    }

    /** @param list<string> $lacks */
    #[DataProvider('otherShapes')]
    public function test_a_file_of_another_shape_is_refused_by_the_name_of_the_column(string $key, string $file, array $lacks): void
    {
        $read = $this->read($this->source(['template' => $key]), $file, ['number' => 'X-1']);
        $this->assertFalse($read->canBeTaken());
        foreach ($lacks as $column) {
            $this->assertStringContainsString('(' . $column . ')', $read->refusals[0]);
        }
    }

    public function test_a_column_a_person_named_is_shown_and_looked_for_by_that_name(): void
    {
        $source = $this->source();
        $source->update(['names_of_columns' => ['label' => 'Movement', 'total' => '=Worth']]);
        $this->get(route('admin.accounting.odoo.settlements.needs', $source->id))->assertOk()->assertSee('movement');
        $this->assertStringNotContainsString('=', $this->get(route('admin.accounting.odoo.settlements.example', $source->id))->streamedContent());
        $this->assertStringContainsString('(movement)', $this->read($source, "Statement Number,Type,=Worth\nS,Sale,1\n")->refusals[0]);
    }

    public function test_the_settlements_are_found_from_the_centre_only_while_they_are_open(): void
    {
        $address = route('admin.accounting.odoo.settlements.index');
        $this->assertStringContainsString($address, view('admin-views.odoo.engine._menu')->render());
        $this->get($address)->assertOk()->assertSee(route('admin.accounting.odoo.shops.index'));
        $this->switch();
        $this->assertStringNotContainsString($address, view('admin-views.odoo.engine._menu')->render());
    }
}
