<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Enums\Fulfillment\StateOfAnAsk;
use App\Models\CarrierBox;
use App\Models\CarrierGood;
use App\Models\CarrierListedGood;
use App\Services\Fulfillment\Depots\DeskDidNotAnswer;
use App\Services\Fulfillment\Depots\GoodsOfACarrier;
use Tests\Support\Fulfillment\SimulatedOto;

/** A thing is looked for at the company before it is made there, by its sku, and a like name makes nothing the same. */
class AProductIsMatchedBeforeItIsMadeTest extends CarrierDeskTestCase
{
    public function test_switched_off_nothing_is_asked_and_nothing_written(): void
    {
        $this->product(1);
        foreach ([
            fn () => $this->goods()->readTheList(self::OTO, ''),
            fn () => $this->goods()->match(self::OTO, '', by: 1),
            fn () => $this->goods()->make(self::OTO, '', 1, '', price: '10', tax: '1.5', by: 1),
            fn () => $this->goods()->makeBox(self::OTO, '', ['name' => 'S', 'length' => 1, 'width' => 1, 'height' => 1]),
        ] as $ask) {
            $this->assertRefused($ask);
        }
        $this->assertSame([], $this->oto->calls);
        $this->assertSame(0, CarrierGood::query()->count() + CarrierListedGood::query()->count() + CarrierBox::query()->count());
    }

    public function test_an_equal_sku_is_matched_and_two_variants_of_a_like_name_stay_two(): void
    {
        $this->switchOn(['matches_goods']);
        $this->product(1, ['name' => 'Cream', 'barcode' => null, 'variation' => json_encode([['type' => 'Red', 'sku' => 'CR-RED', 'price' => 1, 'qty' => 1], ['type' => 'Red-L', 'sku' => 'CR-REDL', 'price' => 1, 'qty' => 1]])]);
        $this->theyHave(['CR-REDL' => ['Cream Red', null], 'X-1' => ['Cream Red', null]]);
        $this->goods()->readTheList(self::OTO, '');

        $this->assertSame(['matched' => 1, 'suggested' => 0], $this->goods()->match(self::OTO, '', by: 1));
        $good = CarrierGood::query()->sole();
        $this->assertSame(['Red-L', 'CR-REDL'], [$good->variant_key, $good->sku]);
        // Another of the two may not take the same sku, whatever a person presses.
        $this->assertRefused(fn () => $this->goods()->approve(self::OTO, '', 1, 'Red', 'CR-REDL', by: 1));
    }

    public function test_a_sku_that_is_there_twice_or_has_another_barcode_waits_for_a_person(): void
    {
        $this->switchOn(['matches_goods']);
        $this->product(1, ['code' => 'SAME', 'barcode' => '111']);
        $this->product(2, ['code' => 'SAME', 'barcode' => '222']);
        $this->product(3, ['barcode' => '333']);
        $this->product(4, ['code' => 'OURS', 'barcode' => '444']);
        $this->theyHave(['SAME' => ['A', null], 'SKU3' => ['B', '999'], 'THEIRS' => ['C', '444']]);
        $this->goods()->readTheList(self::OTO, '');

        $this->assertSame(['matched' => 0, 'suggested' => 2], $this->goods()->match(self::OTO, '', by: 1));
        $this->assertSame([3 => 'sku', 4 => 'barcode'], CarrierGood::query()->orderBy('product_id')->pluck('found_by', 'product_id')->all());

        $refused = CarrierGood::query()->where('product_id', 3)->sole();
        $this->goods()->refuse($refused, by: 1);
        $this->assertSame(['matched' => 0, 'suggested' => 0], $this->goods()->match(self::OTO, '', by: 1));
        $this->assertSame(CarrierGood::MATCHED, $this->goods()->approve(self::OTO, '', 4, '', 'THEIRS', by: 1)->state);
    }

    public function test_it_is_made_once_and_only_after_the_list_was_read(): void
    {
        $this->switchOn(['matches_goods', 'makes_goods']);
        $this->product(1);
        $this->assertRefused(fn () => $this->make(1));
        $this->goods()->readTheList(self::OTO, '');
        $this->assertSame(CarrierGood::MATCHED, $this->make(1)->state);
        foreach (range(1, 9) as $again) {
            $this->assertRefused(fn () => $this->make(1));
        }
        $this->assertSame(1, $this->oto->calledTimes('createProduct'));
        $with = collect($this->oto->calls)->firstWhere('path', 'createProduct')['with'];
        $this->assertSame(['10.125', '1.519'], [$with['price'], $with['taxAmount']]);

        $this->product(2);
        $this->theyHave(['SKU2' => ['Product 2', null]]);
        $this->goods()->readTheList(self::OTO, '');
        $this->assertRefused(fn () => $this->make(2));
    }

    public function test_a_product_whose_answer_was_lost_is_looked_for_and_not_made_again(): void
    {
        $this->switchOn(['matches_goods', 'makes_goods']);
        $this->product(1);
        $this->goods()->readTheList(self::OTO, '');
        $this->oto->once('createProduct', 'cut');
        $this->assertSame(CarrierGood::ASKED, $this->make(1)->state);
        $this->assertRefused(fn () => $this->make(1));
        $this->travel(1)->minutes();
        $this->goods()->readTheList(self::OTO, '');
        $this->assertSame(CarrierGood::MATCHED, CarrierGood::query()->sole()->state);
        $this->assertSame(1, $this->oto->calledTimes('createProduct'));
    }

    public function test_a_list_that_breaks_off_forgets_nothing(): void
    {
        $this->switchOn(['matches_goods']);
        $this->theyHave(array_combine(array_map(static fn (int $n): string => 'L' . $n, range(1, 250)), array_fill(0, 250, ['P', null])));
        $this->assertSame(250, $this->goods()->readTheList(self::OTO, ''));
        $this->assertSame(3, $this->oto->calledTimes('productList'));
        unset($this->oto->products['']['L7']);

        $this->travel(1)->minutes();
        $page = fn () => SimulatedOto::says(['success' => true, 'productCount' => 249, 'products' => array_slice(array_values($this->oto->products['']), 0, 100)]);
        $this->oto->once('productList', $page);
        $this->oto->once('productList', static fn () => SimulatedOto::lost());
        try {
            $this->goods()->readTheList(self::OTO, '');
            $this->fail('it was read');
        } catch (DeskDidNotAnswer) {
            $this->assertSame(250, CarrierListedGood::query()->count());
        }
        $this->goods()->readTheList(self::OTO, '');
        $this->assertSame(249, CarrierListedGood::query()->count());
    }

    public function test_a_box_is_made_once_and_a_carton_is_not_scanned_as_a_piece(): void
    {
        $this->switchOn(['makes_goods']);
        $box = ['name' => 'S', 'length' => 10.5, 'width' => 8, 'height' => 4];
        $this->assertSame(StateOfAnAsk::Done, $this->goods()->makeBox(self::OTO, '', $box)->state);
        $this->assertRefused(fn () => $this->goods()->makeBox(self::OTO, '', $box));
        $this->assertSame(1, $this->oto->calledTimes('addBox'));
        $this->oto->once('addBox', static fn () => SimulatedOto::refuses('OTO1147', 'Box name already exists'));
        $this->assertSame(StateOfAnAsk::Done, $this->goods()->makeBox(self::OTO, '', ['name' => 'M'] + $box)->state);

        $this->product(1);
        $this->assertRefused(fn () => $this->goods()->keepUnit(1, '', ['name' => 'Carton', 'units' => 12, 'barcode' => 'BC1']));
        $this->assertSame(12, $this->goods()->keepUnit(1, '', ['name' => 'Carton', 'units' => 12, 'barcode' => 'CT1'])->units);
    }

    private function make(int $product): CarrierGood
    {
        return $this->goods()->make(self::OTO, '', $product, '', price: '10.125', tax: '1.519', by: 1);
    }

    /** @param array<string, array{string, ?string}> $products */
    private function theyHave(array $products): void
    {
        foreach ($products as $sku => [$name, $barcode]) {
            $this->oto->products[''][$sku] = ['sku' => $sku, 'name' => $name, 'barcode' => $barcode];
        }
    }

    private function goods(): GoodsOfACarrier
    {
        return app(GoodsOfACarrier::class);
    }
}
