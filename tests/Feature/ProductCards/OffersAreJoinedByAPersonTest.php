<?php

namespace Tests\Feature\ProductCards;

use App\Exceptions\CardCannotBeJoinedException;
use App\Models\Product;
use App\Models\ProductCard;
use App\Models\ProductCardOffer;
use App\Models\ProductCardRequest;
use App\Services\ProductCards\CardsOfASeller;
use App\Services\ProductCards\EqualBarcodes;
use App\Services\ProductCards\JoiningOfOffers;
use App\Services\ProductCards\VariantsOfACard;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\SharesCards;
use Tests\TestCase;

/** An equal barcode or a seller proposes; a person joins, refuses or separates. The products themselves are never written to. */
class OffersAreJoinedByAPersonTest extends TestCase
{
    use SharesCards;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopOfCards();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    private function refusal(callable $asked): string
    {
        try {
            $asked();
        } catch (CardCannotBeJoinedException $exception) {
            return $exception->getMessage();
        }

        return 'nothing was refused';
    }

    public function test_an_equal_barcode_of_one_brand_is_only_proposed(): void
    {
        $this->assertSame(2, app(EqualBarcodes::class)->lookFor(), 'each of the two others beside the oldest');
        $this->assertSame(0, app(EqualBarcodes::class)->lookFor(), 'what waits already is not proposed again');
        $this->assertSame(0, ProductCard::query()->count());
    }

    public function test_a_wrong_barcode_or_another_brand_proposes_nothing(): void
    {
        foreach (['6281000000014' => true, '6281000000015' => false, '96385074' => true, '1234567' => false, '0000000000000' => false, 'ABC' => false, '' => false] as $barcode => $isValid) {
            $this->assertSame($isValid, EqualBarcodes::isValid((string) $barcode), (string) $barcode);
        }
        DB::table('products')->update(['barcode' => '6281000000015']);
        $this->assertSame(0, app(EqualBarcodes::class)->lookFor());

        DB::table('products')->update(['barcode' => '6281000000014', 'brand_id' => null]);
        $this->assertSame(0, app(EqualBarcodes::class)->lookFor());
    }

    public function test_what_was_refused_is_not_proposed_again(): void
    {
        app(JoiningOfOffers::class)->refuse(request: $this->request(product: self::OURS, with: self::HOUSE), adminId: 1, reason: 'Another size');
        app(EqualBarcodes::class)->lookFor();

        $this->assertSame(0, ProductCardRequest::query()->where('waits_as', ProductCardRequest::pair(self::OURS, self::HOUSE))->count());
    }

    public function test_joining_and_separating_write_nothing_to_the_products_and_leave_a_line_each(): void
    {
        $products = DB::table('products')->orderBy('id')->get()->toJson();
        DB::table('audit_logs')->delete();
        $this->allThree();
        $offer = ProductCardOffer::query()->where('product_id', self::OURS)->sole();
        app(JoiningOfOffers::class)->separate(offer: $offer, adminId: 1, reason: 'Another size');

        $this->assertSame($products, DB::table('products')->orderBy('id')->get()->toJson());
        $this->assertSame([self::HOUSE, self::THEIRS], $this->places());
        $this->assertEqualsCanonicalizing(['product_card.joined', 'product_card.separated'], DB::table('audit_logs')->distinct()->pluck('action')->all());

        app(JoiningOfOffers::class)->separate(offer: ProductCardOffer::query()->where('product_id', self::THEIRS)->sole(), adminId: 1);
        $this->assertSame([], $this->places(), 'one offer is no card');
        $this->assertNotNull(ProductCard::query()->sole()->closed_at);
        $this->assertSame($products, DB::table('products')->orderBy('id')->get()->toJson());
    }

    public function test_two_who_decide_at_once_cannot_both_be_right(): void
    {
        $request = $this->request(product: self::OURS, with: self::HOUSE);
        $seenByBoth = ProductCardRequest::query()->findOrFail($request->id);
        app(JoiningOfOffers::class)->join(request: $request, adminId: 1);

        $this->assertSame(translate('somebody_decided_about_this_already'), $this->refusal(static fn () => app(JoiningOfOffers::class)->refuse(request: $seenByBoth, adminId: 2, reason: 'No')));
        $this->assertSame(translate('somebody_decided_about_this_already'), $this->refusal(static fn () => app(JoiningOfOffers::class)->join(request: $seenByBoth, adminId: 2)));
        $this->assertSame(2, ProductCardOffer::query()->count());
    }

    public function test_the_database_itself_keeps_a_product_on_one_card_and_a_seller_once_on_it(): void
    {
        $card = $this->join(product: self::OURS, with: self::HOUSE);
        $write = static fn (int $cardId, int $product, int $seller): int => rescue(static fn (): int => (int) DB::table('product_card_offers')->insert(['product_card_id' => $cardId, 'product_id' => $product, 'seller_id' => $seller]), 0, false);

        $this->assertSame(0, $write($card->id + 1, self::OURS, 77));
        $this->assertSame(0, $write($card->id, 99, WholeShop::SHOP_ID));
    }

    public function test_what_is_not_the_same_or_not_of_two_sellers_is_refused_with_a_reason(): void
    {
        DB::table('products')->where('id', self::THEIRS)->update(['added_by' => 'seller', 'user_id' => WholeShop::SHOP_ID]);
        $this->assertSame(translate('both_products_are_of_one_seller'), $this->refusal(fn () => $this->join(product: self::OURS, with: self::THEIRS)));
        $this->join(product: self::OURS, with: self::HOUSE);
        $this->assertSame(translate('this_seller_has_an_offer_on_the_card_already'), $this->refusal(fn () => $this->join(product: self::THEIRS, with: self::HOUSE)));

        DB::table('product_card_requests')->update(['waits_as' => null]);
        DB::table('products')->where('id', self::THEIRS)->update(['user_id' => WholeShop::OTHER_SHOP_ID, 'storefront_country' => 'XX']);
        $this->assertSame(translate('the_two_products_are_sold_in_two_countries'), $this->refusal(fn () => $this->join(product: self::THEIRS, with: self::HOUSE)));
    }

    public function test_variants_match_by_their_words_and_the_rest_a_person_matches(): void
    {
        $product = (new Product())->forceFill(['variation' => json_encode([['type' => 'l-RED'], ['type' => 'Blau-M']])]);

        $this->assertSame(['Red-L' => 'l-RED'], VariantsOfACard::matched(ofTheCard: ['Red-L', 'Blue-M'], product: $product));
        $this->assertSame(['Red-L' => 'l-RED', 'Blue-M' => 'Blau-M'], VariantsOfACard::matched(ofTheCard: ['Red-L', 'Blue-M'], product: $product, chosen: [1 => 'Blau-M']));
        $this->assertSame([], VariantsOfACard::matched(ofTheCard: ['Red-L'], product: $product, chosen: ['']));
    }

    public function test_a_deleted_product_leaves_its_card(): void
    {
        $this->allThree();
        Product::query()->findOrFail(self::HOUSE)->delete();

        $this->assertSame([self::OURS, self::THEIRS], $this->places());
        $this->assertSame(self::OURS, ProductCard::query()->sole()->pictured_by);
    }

    public function test_a_seller_asks_once_and_only_about_goods_of_somebody_else(): void
    {
        $cards = app(CardsOfASeller::class);
        $own = Product::query()->findOrFail(self::OURS);

        $this->assertEqualsCanonicalizing([self::HOUSE, self::THEIRS], $cards->theSameElsewhere(product: $own, words: '')->modelKeys());
        $this->assertSame([self::THEIRS], $cards->theSameElsewhere(product: $own, words: 'lamp 13')->modelKeys());
        $request = $cards->ask(product: $own, withProductId: self::HOUSE, sellerId: WholeShop::SHOP_ID);
        $this->assertSame(translate('these_two_products_wait_for_a_decision_already'), $this->refusal(static fn () => $cards->ask(product: $own, withProductId: self::HOUSE, sellerId: WholeShop::SHOP_ID)));
        $this->assertSame(translate('one_of_the_two_products_is_not_there_any_more'), $this->refusal(static fn () => $cards->ask(product: $own, withProductId: self::OURS, sellerId: WholeShop::SHOP_ID)));

        $this->assertSame(translate('somebody_decided_about_this_already'), $this->refusal(static fn () => $cards->withdraw(request: $request, sellerId: WholeShop::OTHER_SHOP_ID)), 'another seller cannot take it back');
        $cards->withdraw(request: $request, sellerId: WholeShop::SHOP_ID);
        $this->assertSame(ProductCardRequest::WITHDRAWN, $request->fresh()->status);
    }
}
