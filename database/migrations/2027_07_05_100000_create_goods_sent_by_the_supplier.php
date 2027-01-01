<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Goods that a supplier sends straight to the customer, line by line of a sale, and what the supplier charges for them.
 *
 * An order to such a supplier is NOT a row of `purchase_orders`: receiving one of those raises the stock, makes a cost layer and counts as goods on their way to a warehouse of
 * ours. These goods never come to one, so they have tables of their own and nothing that counts stock reads them. The suppliers are the ones of `suppliers`, and a bill is an
 * invoice of `operational_cost_invoices`, as every other company's is.
 *
 * **Additive.** New tables only, all empty: a shop that never switches this on has nothing in them and reads nothing from them.
 */
return new class extends Migration {
    private const TABLES = [
        'direct_supply_closed_books', 'direct_collections', 'supplier_claims', 'supplier_money_uses', 'supplier_money', 'supplier_bill_shares', 'supplier_bills',
        'direct_deliveries', 'direct_order_lines', 'direct_orders', 'supply_sources', 'supply_agreements',
    ];

    public function up(): void
    {
        // Whether the shop buys and sells the goods or only mediates, for one supplier, channel and time. Approved by a second look and never edited after it.
        if (!Schema::hasTable('supply_agreements')) {
            Schema::create('supply_agreements', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('supplier_id')->index();
                $table->string('provider_code', 64)->default('');
                $table->string('sales_channel', 32)->default('');
                $table->unsignedBigInteger('account_id')->default(0);
                $table->string('storefront_country', 8)->default('');
                $table->unsignedBigInteger('legal_entity_id')->default(0);
                $table->string('contract_ref', 120)->nullable();
                $table->string('role', 24);
                $table->decimal('commission_percent', 11, 4)->nullable();
                $table->string('request_sent_by', 8)->default('shop');
                $table->date('starts_on');
                $table->date('ends_on')->nullable();
                $table->string('status', 16)->default('draft')->index();
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->unsignedBigInteger('withdrawn_by')->nullable();
                $table->timestamp('withdrawn_at')->nullable();
                $table->timestamps();
            });
        }

        // Where the goods of one line of a sale come from, whose they are, who holds them and who sends them.
        if (!Schema::hasTable('supply_sources')) {
            Schema::create('supply_sources', static function (Blueprint $table): void {
                $table->id();
                $table->string('line_type', 32);
                $table->unsignedBigInteger('line_id');
                $table->string('sale_type', 24);
                $table->unsignedBigInteger('sale_id');
                $table->unsignedBigInteger('order_id')->nullable()->index();
                $table->unsignedBigInteger('external_order_mapping_id')->nullable()->index();
                $table->unsignedBigInteger('product_id')->nullable()->index();
                $table->string('source', 32)->index();
                $table->string('goods_of', 24);
                $table->string('held_by', 24);
                $table->string('sent_by', 24);
                $table->unsignedBigInteger('supplier_id')->nullable()->index();
                $table->unsignedBigInteger('agreement_id')->nullable()->index();
                $table->string('role', 24)->nullable();
                $table->decimal('commission_percent', 11, 4)->nullable();
                $table->string('decided_from', 24);
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->string('note', 500)->nullable();
                $table->timestamps();
                $table->unique(['line_type', 'line_id'], 'supply_sources_line_unique');
                $table->index(['sale_type', 'sale_id'], 'supply_sources_sale_idx');
            });
        }

        // One request to one supplier for one sale. `once_key` is empty again when a request is called off, and only then may another take its place.
        if (!Schema::hasTable('direct_orders')) {
            Schema::create('direct_orders', static function (Blueprint $table): void {
                $table->id();
                $table->string('reference', 40)->unique();
                $table->string('once_key', 64)->nullable()->unique();
                $table->unsignedBigInteger('supplier_id')->index();
                $table->unsignedBigInteger('agreement_id')->nullable()->index();
                $table->string('role', 24);
                $table->string('sale_type', 24);
                $table->unsignedBigInteger('sale_id');
                $table->unsignedBigInteger('order_id')->nullable()->index();
                $table->unsignedBigInteger('external_order_mapping_id')->nullable()->index();
                $table->string('sales_channel', 32)->default('');
                $table->unsignedBigInteger('account_id')->nullable();
                $table->string('storefront_country', 8)->default('');
                $table->unsignedBigInteger('legal_entity_id')->nullable()->index();
                $table->string('currency', 8);
                $table->string('request_sent_by', 8);
                $table->string('state', 24)->index();
                $table->string('supplier_order_number', 120)->nullable()->index();
                $table->unsignedBigInteger('provider_fulfillment_id')->nullable()->unique();
                $table->string('carrier', 80)->nullable();
                $table->string('tracking_number', 120)->nullable();
                $table->unsignedInteger('version')->default(1);
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('accepted_at')->nullable();
                $table->timestamp('called_off_at')->nullable();
                $table->string('called_off_why', 500)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['sale_type', 'sale_id'], 'direct_orders_sale_idx');
            });
        }

        if (!Schema::hasTable('direct_order_lines')) {
            Schema::create('direct_order_lines', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('direct_order_id');
                $table->unsignedBigInteger('supply_source_id')->index();
                $table->string('line_type', 32);
                $table->unsignedBigInteger('line_id');
                $table->unsignedBigInteger('product_id')->nullable()->index();
                $table->string('sku', 191)->nullable()->index();
                $table->string('description', 500)->nullable();
                $table->decimal('quantity', 20, 6);
                $table->decimal('quantity_called_off', 20, 6)->default(0);
                // What the supplier said the goods cost. Empty where nobody said it: an unknown cost is not a cost of nothing.
                $table->decimal('unit_cost', 20, 6)->nullable();
                $table->string('currency', 8);
                $table->timestamps();
                $table->unique(['direct_order_id', 'line_type', 'line_id'], 'direct_order_lines_unique');
                $table->index(['line_type', 'line_id'], 'direct_order_lines_sale_line_idx');
            });
        }

        // From the supplier to the customer, and back. Only ever added to, and no row of it is a movement of stock.
        if (!Schema::hasTable('direct_deliveries')) {
            Schema::create('direct_deliveries', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('direct_order_line_id')->index();
                $table->string('once_key', 64)->unique();
                $table->string('kind', 24);
                $table->decimal('quantity', 20, 6);
                $table->decimal('unit_cost', 20, 6)->nullable();
                $table->string('currency', 8);
                $table->string('tracking_number', 120)->nullable();
                $table->string('reference', 120)->nullable();
                $table->string('told_by', 24);
                $table->timestamp('happened_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        // What an invoice of `operational_cost_invoices` is when a supplier sends it for such goods: whose books it is for and which bill a credit note puts right.
        if (!Schema::hasTable('supplier_bills')) {
            Schema::create('supplier_bills', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('invoice_id')->unique();
                $table->unsignedBigInteger('supplier_id')->index();
                $table->unsignedBigInteger('legal_entity_id')->nullable()->index();
                $table->string('kind', 16);
                $table->unsignedBigInteger('corrects_invoice_id')->nullable()->index();
                $table->date('due_on')->nullable();
                $table->string('tax_state', 16)->default('undecided');
                $table->string('file_name', 255)->nullable();
                $table->timestamps();
            });
        }

        // How a line of a supplier's bill is divided over the lines it is for. The parts never exceed the line of the bill.
        if (!Schema::hasTable('supplier_bill_shares')) {
            Schema::create('supplier_bill_shares', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('invoice_id')->index();
                $table->unsignedBigInteger('invoice_item_id');
                $table->unsignedBigInteger('direct_order_line_id')->index();
                $table->unsignedBigInteger('claim_id')->nullable()->index();
                $table->string('kind', 16);
                $table->decimal('quantity', 20, 6);
                $table->decimal('amount', 20, 6);
                $table->decimal('tax_amount', 20, 6)->nullable();
                $table->string('currency', 8);
                // The rate of the day the bill was approved, kept: a later rate changes nothing that was booked.
                $table->decimal('rate', 24, 10)->nullable();
                $table->date('rate_on')->nullable();
                $table->decimal('base_amount', 20, 6)->nullable();
                $table->string('base_currency', 8)->nullable();
                $table->boolean('counts')->default(false);
                $table->unsignedBigInteger('entry_id')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->unique(['invoice_item_id', 'direct_order_line_id'], 'supplier_bill_shares_unique');
            });
        }

        // What was given to a supplier: for a bill, ahead of it, or into their wallet. It is money, never a cost.
        if (!Schema::hasTable('supplier_money')) {
            Schema::create('supplier_money', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('supplier_id');
                $table->unsignedBigInteger('legal_entity_id')->nullable();
                $table->string('kind', 24);
                $table->string('once_key', 64)->unique();
                $table->string('reference', 120);
                $table->decimal('amount', 20, 6);
                $table->string('currency', 8);
                $table->date('happened_on');
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['supplier_id', 'currency'], 'supplier_money_supplier_idx');
            });
        }

        if (!Schema::hasTable('supplier_money_uses')) {
            Schema::create('supplier_money_uses', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('supplier_money_id')->index();
                $table->unsignedBigInteger('invoice_id')->index();
                $table->string('once_key', 64)->unique();
                $table->decimal('amount', 20, 6);
                $table->string('currency', 8);
                $table->date('used_on');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        // What a supplier owes us back and has not credited yet. It stays open until a credit note of theirs covers it or a person gives it up with a reason.
        if (!Schema::hasTable('supplier_claims')) {
            Schema::create('supplier_claims', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('supplier_id')->index();
                $table->unsignedBigInteger('direct_order_line_id')->index();
                $table->string('once_key', 64)->unique();
                $table->string('reason', 24);
                $table->string('reference', 120);
                $table->decimal('quantity', 20, 6);
                $table->decimal('amount', 20, 6)->nullable();
                $table->string('currency', 8);
                $table->string('state', 16)->default('open')->index();
                $table->date('opened_on');
                $table->unsignedBigInteger('opened_by')->nullable();
                $table->unsignedBigInteger('closed_by')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->string('closed_why', 500)->nullable();
                $table->timestamps();
            });
        }

        // What was collected from the customer for such an order, by whom, and whether it was handed over. It never nets what is owed to the supplier by itself.
        if (!Schema::hasTable('direct_collections')) {
            Schema::create('direct_collections', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('direct_order_id')->index();
                $table->string('once_key', 64)->unique();
                $table->string('kind', 24);
                $table->string('collected_by', 16);
                $table->string('reference', 120);
                $table->decimal('amount', 20, 6);
                $table->string('currency', 8);
                $table->date('happened_on');
                $table->unsignedBigInteger('invoice_id')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        // Until which day the books of a company are closed, for the costs of these lines. The last row counts; a later finding is written into the open days.
        if (!Schema::hasTable('direct_supply_closed_books')) {
            Schema::create('direct_supply_closed_books', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legal_entity_id')->default(0)->index();
                $table->date('closed_until');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
};
