<?php

namespace Tests\Feature\SellersSupervised;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** Whether a new product of a seller waits for the administration is one question, asked by the panel, both apps and the sheet alike. */
class ANewProductIsLookedAtWhateverDoorItCameThroughTest extends SupervisedSellersTestCase
{
    use SavesProductsAsASeller;

    /** @return array<string, array{string}> */
    public static function everyWayIn(): array
    {
        return self::everyDoor() + ['the sheet' => ['the sheet']];
    }

    #[DataProvider('everyWayIn')]
    public function test_a_category_that_asks_for_a_look_gets_it_at_every_door(string $door): void
    {
        $this->assertSame(1, (int) $this->add($door, [])->request_status, 'as shipped nobody looks');

        DB::table('category_governance')->insert(['category_id' => 1, 'requires_moderation' => 1]);
        $this->assertSame(0, (int) $this->add($door, [])->request_status);

        DB::table('category_governance')->update(['category_id' => 2]);
        $this->assertSame(0, (int) $this->add($door, ['sub_category_id' => 2])->request_status, 'the category beneath asks');
        $this->assertSame(1, (int) $this->add($door, [])->request_status);
    }

    #[DataProvider('everyWayIn')]
    public function test_a_shop_that_looks_at_every_new_product_looks_at_every_door(string $door): void
    {
        $this->say(['new_product_approval' => 1]);

        $this->assertSame(0, (int) $this->add($door, [])->request_status);
    }
}
