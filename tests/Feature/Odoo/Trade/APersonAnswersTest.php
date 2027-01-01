<?php

namespace Tests\Feature\Odoo\Trade;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooHeard;
use App\Models\Odoo\TradeQuestion;
use App\Models\Odoo\TradeUnit;
use App\Models\Supplier;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\Catalogue\TellsCatalogue;
use App\Services\Odoo\Trade\Questions\AnswerRefused;
use App\Services\Odoo\Trade\Questions\AnswersTradeQuestions;
use Closure;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsTradeWithOdoo;
use Tests\TestCase;

class APersonAnswersTest extends TestCase
{
    use BuildsTradeWithOdoo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheTrade();
        $this->tieUnitAndCategory();
    }

    public function test_an_article_is_tied_by_hand_and_the_difference_is_asked_next(): void
    {
        $this->lamp(extra: ['weight_grams' => 500]);
        [$template, $variant] = $this->articleThere(code: 'OTHER', weight: '0.75');
        $this->hear($template);

        $this->assertNull($this->answers()->tie(scope: $this->scope, question: $this->open(), seen: $this->open()->fingerprint, target: 1, adminId: 9));

        $this->assertEquals($template, $this->remoteOf(model: 'product.template'));
        $this->assertEquals($variant, $this->remoteOf(model: 'product.product'));
        $this->assertSame(500, (int) DB::table('products')->value('weight_grams'), 'a tie takes no value');
        $this->assertSame(1, DB::table('odoo_trail')->where(['what' => 'trade_answered', 'admin_id' => 9])->count());

        $this->assertSame(InboundResult::Conflict, $this->hear($template));
        $asked = $this->open();
        $this->answers()->choose(scope: $this->scope, question: $asked, seen: $asked->fingerprint, sides: ['weight' => 'odoo', 'price' => 'odoo'], adminId: 9);
        $this->assertSame(InboundResult::Updated, $this->hear($template));
        $this->assertSame(750, (int) DB::table('products')->value('weight_grams'));
        $this->assertSame(0, TradeQuestion::where('state', '!=', TradeQuestion::CLOSED)->count());
    }

    public function test_variants_that_no_code_names_are_paired_by_hand_and_never_two_with_one(): void
    {
        $this->lampOfManyKinds();
        $template = $this->odoo->put(model: 'product.template', values: ['name' => 'Lamps', 'sale_ok' => true, 'weight' => '0']);
        $ids = [];
        foreach (['MANY2-0', 'X1', 'X2'] as $code) {
            $ids[] = $this->odoo->put(model: 'product.product', values: ['product_tmpl_id' => [$template->id, 'Lamps'], 'default_code' => $code, 'barcode' => false, 'display_name' => "Lamp {$code}"])->id;
        }
        $this->hear($template);
        $asked = $this->open();
        $tie = fn (array $pairs): ?array => $this->answers()->tie(scope: $this->scope, question: $asked, seen: $asked->fingerprint, target: 2, adminId: 9, pairs: $pairs);

        $left = $tie([]);
        $this->assertSame($ids, array_keys($left['variants']));
        $this->assertSame(['Black-S', 'Black-X-L', 'Dark Red-S', 'Dark Red-X-L'], $left['lines']);
        $this->refusedFor('two_variants_cannot_be_one', fn () => $tie([$ids[0] => 'Black-S', $ids[1] => 'Black-S', $ids[2] => null]));
        $this->refusedFor('two_variants_cannot_be_one', fn () => $tie([$ids[0] => 'Green', $ids[1] => null, $ids[2] => null]));
        $this->assertNull($this->remoteOf(model: 'product.template', id: 2));

        $this->assertNull($tie([$ids[0] => 'Black-S', $ids[1] => 'Dark Red-X-L', $ids[2] => null]));
        $this->assertSame($ids[1], $this->remoteOf(model: 'product.product', id: 2, line: 'Dark Red-X-L')->id);
        $this->assertNull($this->remoteOf(model: 'product.product', id: 2, line: 'Black-X-L'));
    }

    public function test_an_answer_holds_for_what_was_seen_and_only_once(): void
    {
        $this->lamp();
        $this->lamp(id: 3);
        [$template] = $this->articleThere(code: 'OTHER');
        $this->hear($template);
        $asked = $this->open();

        $this->refusedFor('it_has_changed_since', fn () => $this->answers()->decide(scope: $this->scope, question: $asked, seen: 'older', answer: 'apart', adminId: 9));
        $elsewhere = new OdooScope(id: 2, installation: 'shop', accountId: 5, database: 'books', companyId: 2, storefrontCountry: 'KW');
        $this->refusedFor('it_has_changed_since', fn () => $this->answers()->decide(scope: $elsewhere, question: $asked, seen: $asked->fingerprint, answer: 'apart', adminId: 9));
        $this->answers()->tie(scope: $this->scope, question: $asked, seen: $asked->fingerprint, target: 1, adminId: 9);
        $this->refusedFor('it_has_changed_since', fn () => $this->answers()->tie(scope: $this->scope, question: $asked, seen: $asked->fingerprint, target: 3, adminId: 10));

        [$second] = $this->articleThere(code: 'THIRD');
        $this->hear($second);
        $this->refusedFor('one_of_them_is_tied_already', fn () => $this->answers()->tie(scope: $this->scope, question: $this->open(), seen: $this->open()->fingerprint, target: 1, adminId: 9));
        $this->assertSame(TradeQuestion::OPEN, $this->open()->state, 'a refused answer leaves the question');
    }

    public function test_left_apart_and_made_new(): void
    {
        [$apart] = $this->articleThere(code: 'APART');
        [$made] = $this->articleThere(code: 'MADE');
        foreach ([[$apart, 'apart', InboundResult::OutOfScope], [$made, 'create', InboundResult::Created]] as [$ref, $answer, $result]) {
            $this->hear($ref);
            $this->answers()->decide(scope: $this->scope, question: $this->open(), seen: $this->open()->fingerprint, answer: $answer, adminId: 9);
            $this->assertSame($result, $this->hear($ref));
        }
        $this->assertSame([['MADE', 0]], DB::table('products')->get(['code', 'status'])->map(static fn (object $row): array => [$row->code, (int) $row->status])->all());
    }

    public function test_only_sure_ones_are_tied_together(): void
    {
        $this->lamp();
        $this->lamp(id: 3);
        [$sure] = $this->articleThere(code: 'LAMP1');
        [$other] = $this->articleThere(code: 'NOBODY');
        $this->hear($sure);
        $this->hear($other);

        $this->assertSame(['tied' => 1, 'left' => 0], $this->answers()->tieTheSureOnes(scope: $this->scope, questionIds: TradeQuestion::pluck('id')->all(), adminId: 9));
        $this->assertEquals($sure, $this->remoteOf(model: 'product.template'));
        $this->assertSame($other->id, $this->open()->remote_id);
    }

    public function test_a_tied_unit_brings_back_what_waited_for_it(): void
    {
        $this->lamp(extra: ['unit' => 'kg']);
        $this->tell(domain: OdooDomain::Catalogue, name: TellsCatalogue::PRODUCT_CHANGED, type: 'product', id: 1);
        $this->assertSame('its_unit_is_not_tied', $this->open()->reason);
        TradeUnit::create(['scope_id' => 1, 'remote_id' => 12, 'name' => 'kg', 'family' => 'category:2', 'numerator' => '1', 'denominator' => '1', 'is_active' => true]);
        $this->odoo->events = [];

        $this->refusedFor('it_is_not_there', fn () => $this->answers()->tieUnit(scope: $this->scope, unit: 'kg', remoteId: 99, adminId: 9));
        $this->refusedFor('it_is_not_there', fn () => $this->answers()->tieUnit(scope: $this->scope, unit: 'nothing', remoteId: 12, adminId: 9));
        $this->answers()->tieUnit(scope: $this->scope, unit: 'kg', remoteId: 12, adminId: 9);

        $this->assertSame([TellsCatalogue::PRODUCT_CHANGED], array_column($this->odoo->events, 'name'));
        $this->tell(domain: OdooDomain::Catalogue, name: TellsCatalogue::PRODUCT_CHANGED, type: 'product', id: 1);
        $this->assertSame(12, $this->odoo->records['product.template'][$this->remoteOf(model: 'product.template')->id]['uom_id']);
        $this->assertSame(0, TradeQuestion::where('state', TradeQuestion::OPEN)->count());
    }

    public function test_what_was_refused_is_tried_again_and_asks_odoo_to_be_read_again(): void
    {
        $refused = TradeQuestion::create(['scope_id' => 1, 'domain' => 'catalogue', 'kind' => 'refused', 'model' => 'product.template', 'remote_id' => 70, 'local_type' => '', 'local_id' => '', 'local_line' => '', 'label' => 'Set', 'reason' => 'its_category_is_not_tied', 'details' => [], 'fingerprint' => 'f', 'state' => 'open']);
        OdooHeard::query()->create(['scope_id' => 1, 'domain' => 'catalogue', 'model' => 'product.template', 'remote_id' => 70, 'digest' => 'd', 'state' => 'refused']);

        $this->answers()->lookAgain(scope: $this->scope, question: $refused, seen: 'f', adminId: 9);

        $this->assertSame([TradeQuestion::CLOSED, OdooHeard::WAITING], [$refused->fresh()->state, OdooHeard::query()->value('state')]);
    }

    public function test_a_supplier_is_tied_and_gains_nothing_else(): void
    {
        $supplier = Supplier::create(['name' => 'Works', 'status' => 'active']);
        $partner = $this->odoo->put(model: 'res.partner', values: ['name' => 'The Works', 'supplier_rank' => 1, 'phone' => '123', 'parent_id' => false]);
        $this->hear($partner);
        $this->answers()->tie(scope: $this->scope, question: $this->open(), seen: $this->open()->fingerprint, target: $supplier->id, adminId: 9);

        $this->assertSame(['Works', null], [$supplier->fresh()->name, $supplier->fresh()->phone]);
        $this->assertSame(0, DB::table('users')->count());
    }

    private function answers(): AnswersTradeQuestions
    {
        return app(AnswersTradeQuestions::class);
    }

    private function open(): TradeQuestion
    {
        return TradeQuestion::where('state', TradeQuestion::OPEN)->sole();
    }

    private function refusedFor(string $reason, Closure $work): void
    {
        try {
            $work();
        } catch (AnswerRefused $refused) {
            $this->assertSame($reason, $refused->getMessage());

            return;
        }
        $this->fail("It was not refused for {$reason}.");
    }

    private function remoteOf(string $model, int $id = 1, string $line = ''): ?RemoteRef
    {
        return $this->odoo->remoteOf(scope: $this->scope, local: new LocalRef(type: 'product', id: (string) $id, line: $line), model: $model);
    }

    /** @return array{0: RemoteRef, 1: RemoteRef} */
    private function articleThere(string $code, string $weight = '0'): array
    {
        $template = $this->odoo->put(model: 'product.template', values: ['name' => "Article {$code}", 'sale_ok' => true, 'type' => 'consu', 'is_storable' => true, 'categ_id' => [7, 'Lamps'], 'uom_id' => [1, 'Units'], 'weight' => $weight, 'weight_uom_name' => 'kg']);

        return [$template, $this->odoo->put(model: 'product.product', values: ['product_tmpl_id' => [$template->id, 'Article'], 'default_code' => $code, 'barcode' => false, 'display_name' => $code])];
    }
}
