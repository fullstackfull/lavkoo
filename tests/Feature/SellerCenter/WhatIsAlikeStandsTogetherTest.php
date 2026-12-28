<?php

namespace Tests\Feature\SellerCenter;

use App\Http\Controllers\Seller\IssueController;
use App\Http\Middleware\SellerApiAuthMiddleware;
use App\Models\Seller;
use App\Models\SellerInsight;
use App\Models\SellerStaff;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\SellerCenter\IssuePiles;
use App\Services\SellerCenter\IssueSubjects;
use App\Services\SellerCenter\Lists\IssueList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** Fourteen late orders are one matter with fourteen orders in it: the desk of a shop shows what there is to do, not how many rows were written. */
final class WhatIsAlikeStandsTogetherTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        SellerInsight::query()->delete();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_gravest_pile_comes_first_and_carries_the_number_of_all_that_is_open(): void
    {
        foreach (range(1, 14) as $order) {
            $this->noticed('insight_order_late', $order === 1 ? 'critical' : 'high', ['entity_type' => 'order', 'entity_id' => $order, 'action_key' => 'open_order', 'action_params' => ['order_id' => $order], 'due_at' => now()->subHours($order)]);
        }
        $this->noticed('insight_listing_incomplete', 'low');
        $this->noticed('insight_order_late', 'critical', ['status' => 'resolved']);
        $this->noticed('insight_order_late', 'critical', ['seller_id' => WholeShop::OTHER_SHOP_ID]);

        $piles = $this->piles();

        $this->assertSame(['insight_order_late', 'insight_listing_incomplete'], array_column($piles, 'title'));
        $this->assertSame([14, 1], [$piles[0]['count'], $piles[0]['pressing']]);
        $this->assertCount(IssuePiles::LAID_OUT, $piles[0]['issues']);
        $this->assertSame(1, (int) $piles[0]['issues'][0]->entity_id, 'the gravest lies on top');
        parse_str((string) parse_url($piles[0]['together']['href'], PHP_URL_QUERY), $asked);
        $this->assertCount(14, explode(',', $asked['ids']), 'the step for all of them opens exactly these orders');
    }

    public function test_what_was_searched_or_narrowed_to_one_matter_is_read_line_by_line(): void
    {
        $this->noticed('insight_order_late', 'high');
        $this->noticed('insight_listing_incomplete', 'low');
        $list = app(IssueList::class);
        $asked = Request::create('/vendor/issues', parameters: ['kind' => 'insight_order_late']);

        $this->assertTrue($list->isPutTogether(Request::create('/vendor/issues')));
        $this->assertTrue($list->isPutTogether(Request::create('/vendor/issues', parameters: ['q' => ''])));
        $this->assertFalse($list->isPutTogether($asked));
        $this->assertFalse($list->isPutTogether(Request::create('/vendor/issues', parameters: ['tab' => 'resolved'])));
        $this->assertSame(['insight_order_late'], collect($list->paginate(WholeShop::SHOP_ID, $asked)->items())->pluck('title')->all());
    }

    public function test_a_thing_is_known_by_its_goods_and_only_to_whoever_may_read_them(): void
    {
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['added_by' => 'seller', 'user_id' => WholeShop::SHOP_ID, 'name' => 'Test cream']);
        DB::table('products')->where('id', WholeShop::OTHER_PRODUCT)->update(['added_by' => 'seller', 'user_id' => WholeShop::OTHER_SHOP_ID, 'name' => 'Test of the other shop']);
        $own = $this->noticed('insight_out_of_stock', 'high', ['entity_type' => 'product', 'entity_id' => WholeShop::PRODUCT]);
        $foreign = $this->noticed('insight_out_of_stock', 'high', ['entity_type' => 'product', 'entity_id' => WholeShop::OTHER_PRODUCT]);
        $owner = SellerPrincipal::owner(Seller::findOrFail(WholeShop::SHOP_ID));

        $subjects = app(IssueSubjects::class)->of([$own, $foreign], $owner);

        $this->assertSame([$own->id], array_keys($subjects));
        $this->assertSame('Test cream', $subjects[$own->id]['name']);
    }

    public function test_the_page_of_an_issue_names_the_goods_only_to_whoever_may_read_them(): void
    {
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['added_by' => 'seller', 'user_id' => WholeShop::SHOP_ID, 'name' => 'Test cream']);
        $issue = $this->noticed('insight_out_of_stock', 'high', ['entity_type' => 'product', 'entity_id' => WholeShop::PRODUCT]);
        $seller = Seller::findOrFail(WholeShop::SHOP_ID);
        $clerk = (new SellerStaff())->forceFill(['id' => 5, 'seller_id' => WholeShop::SHOP_ID, 'name' => 'Test clerk']);
        $named = function (SellerPrincipal $reader) use ($issue): array {
            $request = Request::create("/vendor/issues/{$issue->id}");
            $request->attributes->set(SellerApiAuthMiddleware::PRINCIPAL, $reader);

            return app(IssueController::class)->show($request, $issue->id)->getData()['touched']['products']->pluck('name')->all();
        };

        $this->assertSame(['Test cream'], $named(SellerPrincipal::owner($seller)));
        $this->assertSame(['Test cream'], $named(SellerPrincipal::staff($seller, $clerk, ['products.view'])));
        $this->assertSame([], $named(SellerPrincipal::staff($seller, $clerk, ['orders.view'])));
    }

    /** @return list<array<string, mixed>> */
    private function piles(): array
    {
        return app(IssuePiles::class)->of(app(IssueList::class)->query(WholeShop::SHOP_ID, Request::create('/vendor/issues')));
    }

    /** @param array<string, mixed> $with */
    private function noticed(string $title, string $severity, array $with = []): SellerInsight
    {
        static $number = 0;

        return SellerInsight::forceCreate([...[
            'seller_id' => WholeShop::SHOP_ID, 'type' => 'TEST', 'category' => 'orders', 'severity' => $severity, 'status' => 'open', 'title' => $title, 'body' => 'Test ' . ++$number,
            'fingerprint' => "test-{$number}", 'first_detected_at' => now(), 'last_detected_at' => now(), 'metadata' => [],
        ], ...$with]);
    }
}
