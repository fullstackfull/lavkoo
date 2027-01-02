<?php

namespace Tests\Unit\SalesChannels;

use App\Enums\SalesChannels\ChannelWriteSide;
use App\Enums\SalesChannels\IntegrationCapability;
use App\Services\Accounting\Odoo\OdooOperations;
use App\Services\SalesChannels\Support\ChannelOperations;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;
use ReflectionParameter;
use Tests\TestCase;

/**
 * Every call a channel can be sent is on the list, and every WRITE on it says which side of a stopped market it is on.
 *
 * A stopped market offers nothing new for sale and finishes what was already bought (I2-09, GCC-12, A1-02), and the one door every call
 * goes through ({@see \App\Services\SalesChannels\Support\ChannelHttp}) can only tell the two apart by what the operation says of itself.
 * So the list below is written out rather than derived: a new write is red here until somebody has decided what a stopped market does with
 * it, and a write that changes sides is a line in this file and not a word in a list of forty.
 */
class ChannelOperationsTest extends TestCase
{
    /**
     * The writes that serve an order a buyer has already placed.
     *
     * Where one is not obvious: a webhook and a notification are how an order and each change to it reach us, a decision on a return is
     * money the buyer is owed or an answer they are waiting for, a line that cannot be supplied is the rest of the order's fate, and a
     * journal entry records a cost that has been incurred. None of them puts anything on sale.
     */
    private const FINISHES_A_PLACED_ORDER = [
        'amazon.notifications_write',
        'amazon.order_confirm_shipment',
        'noon.fbpi_order_update',
        'noon.noon_logistics_awbs_get',
        'noon.shipment_awbs_add',
        'noon.shipment_cancel',
        'noon.shipment_create',
        'odoo.create_draft_entry',
        'odoo.engine_write',
        'trendyol.claims_approve',
        'trendyol.claims_reject',
        'trendyol.orders_invoice_link',
        'trendyol.orders_picking',
        'trendyol.orders_tracking',
        'trendyol.orders_unsupplied',
        'trendyol.package_multi_split',
        'trendyol.package_quantity_split',
        'trendyol.package_split',
        'trendyol.package_split_packages',
        'trendyol.webhooks_write',
    ];

    /**
     * The writes that change what a buyer is shown or may buy.
     *
     * `amazon.listings_validate` submits nothing and is here all the same: it is the preview of a price or a quantity, and serves no order.
     * Archiving a product and deleting a product group take something OFF sale, which is a change of the offer like any other.
     */
    private const CHANGES_WHAT_IS_OFFERED = [
        'amazon.feeds_create',
        'amazon.feeds_create_document',
        'amazon.feeds_upload',
        'amazon.listings_patch_content',
        'amazon.listings_patch_price',
        'amazon.listings_patch_quantity',
        'amazon.listings_put',
        'amazon.listings_validate',
        'noon.barcode_map',
        'noon.pricing_upsert',
        'noon.product_group_delete',
        'noon.product_group_upsert',
        'noon.product_upsert',
        'noon.sku_batch_map',
        'noon.stock_update',
        'trendyol.price_inventory_update',
        'trendyol.products_archive',
        'trendyol.products_create',
        'trendyol.products_unlock',
        'trendyol.products_update',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        ChannelOperations::flush();
        $this->beforeApplicationDestroyed(static fn () => ChannelOperations::flush());
    }

    public function test_every_registered_write_says_which_side_of_a_stopped_market_it_is_on(): void
    {
        $this->assertNotEmpty(ChannelOperations::operationsOfKind(ChannelOperations::WRITE), 'no write is registered, so nothing here is checked');
        $this->assertSame(
            [],
            $this->writesThatDoNotSay(),
            'these writes do not say whether they finish an order that was already placed or change what is offered for sale: '
            . 'say it on the entry, and enter the write in one of the two lists of this file',
        );
    }

    public function test_the_side_each_write_is_on_is_the_one_decided_for_it(): void
    {
        $sides = [];
        foreach (ChannelOperations::operationsOfKind(ChannelOperations::WRITE) as $operation) {
            $sides[ChannelOperations::sideOf($operation)?->value ?? 'unsaid'][] = $operation;
        }
        array_walk($sides, static fn (array &$operations): bool => sort($operations));

        $this->assertSame(self::FINISHES_A_PLACED_ORDER, $sides[ChannelWriteSide::FinishesAPlacedOrder->value] ?? []);
        $this->assertSame(self::CHANGES_WHAT_IS_OFFERED, $sides[ChannelWriteSide::ChangesWhatIsOffered->value] ?? []);
    }

    /** An entry written in a hurry must not get a side it never chose. */
    public function test_an_entry_cannot_be_written_without_saying_its_side(): void
    {
        $side = array_values(array_filter(
            (new ReflectionMethod(ChannelOperations::class, 'write'))->getParameters(),
            static fn (ReflectionParameter $parameter): bool => $parameter->getName() === 'side',
        ));

        $this->assertCount(1, $side);
        $this->assertFalse($side[0]->isOptional());
    }

    /** The teeth of the two above: a write that was registered without its side is named, and until it says so it is not let through a stop. */
    public function test_a_write_registered_without_its_side_is_named_and_is_not_taken_to_finish_an_order(): void
    {
        ChannelOperations::register(['trendyol.a_new_write' => [
            'kind' => ChannelOperations::WRITE, 'methods' => ['POST'],
            'capabilities' => [IntegrationCapability::FulfillmentDispatch], 'scopes' => ['fulfillment_dispatch'],
        ]]);

        $this->assertSame(['trendyol.a_new_write'], $this->writesThatDoNotSay());
        $this->assertFalse(ChannelOperations::finishesAPlacedOrder('trendyol.a_new_write'));
    }

    public function test_a_call_that_changes_nothing_has_no_side(): void
    {
        foreach ([ChannelOperations::READ, ChannelOperations::AUTH] as $kind) {
            foreach (ChannelOperations::operationsOfKind($kind) as $operation) {
                $this->assertNull(ChannelOperations::sideOf($operation), "'{$operation}' changes nothing at a channel and names a side");
            }
        }
    }

    /**
     * The transport refuses an operation that is not on the list, so a call somebody adds and forgets to register reaches no channel. It
     * is found here, by reading the code, and not by an operator whose button does nothing.
     */
    public function test_every_operation_the_code_names_is_registered_or_named_as_left_out(): void
    {
        $named = $this->operationsTheCodeNames();
        $this->assertContains('trendyol.orders_picking', $named, 'the scan does not see a call that is made, so it proves nothing');

        $this->assertSame([], array_values(array_filter(
            $named,
            static fn (string $operation): bool => !ChannelOperations::isRegistered($operation)
                && !array_key_exists($operation, OdooOperations::deliberatelyNotRegistered()),
        )), 'these operations are named by the code and are on no list, so the transport refuses them');
    }

    /** @return list<string> */
    private function writesThatDoNotSay(): array
    {
        return array_values(array_filter(
            ChannelOperations::operationsOfKind(ChannelOperations::WRITE),
            static fn (string $operation): bool => ChannelOperations::sideOf($operation) === null,
        ));
    }

    /**
     * Every quoted `channel.operation` in the code that talks to a channel, comments left out. `config('odoo.…')` is a setting and not an
     * operation, and the only place the two spellings meet.
     *
     * @return list<string>
     */
    private function operationsTheCodeNames(): array
    {
        $names = [];
        foreach (['Services/SalesChannels', 'Services/Accounting', 'Http/Controllers', 'Console/Commands', 'Jobs'] as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path($directory), FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    preg_match_all("/(?<!config\()'((?:amazon|trendyol|noon|odoo)\.[a-z0-9_]+)'/", php_strip_whitespace($file->getPathname()), $found);
                    $names = [...$names, ...$found[1]];
                }
            }
        }

        return array_values(array_unique($names));
    }
}
