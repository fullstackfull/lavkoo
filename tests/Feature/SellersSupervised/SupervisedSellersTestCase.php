<?php

namespace Tests\Feature\SellersSupervised;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\Product;
use App\Models\Seller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** A whole shop with two outside sellers, an owner in its panel, and everything of the supervision as it ships. */
abstract class SupervisedSellersTestCase extends TestCase
{
    use BuildsAuditLogTable;
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->buildAuditLogTable();
        DB::table('audit_logs')->delete();
        $this->say(['new_product_approval' => 0, 'refund_day_limit' => 7, 'sales_commission' => 10]);
        DB::table('category_governance')->delete();
        DB::table('commission_rules')->delete();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @param array<string, mixed> $settings */
    protected function say(array $settings): void
    {
        foreach ($settings as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => is_array($value) ? json_encode($value) : $value]);
        }
        clearWebConfigCacheKeys();
    }

    protected function asTheOwner(): static
    {
        return $this->actingAs(Admin::query()->findOrFail(1), 'admin');
    }

    protected function asTheShop(int $sellerId = WholeShop::SHOP_ID): static
    {
        return $this->actingAs(Seller::query()->findOrFail($sellerId), 'seller');
    }

    protected function product(int $id = WholeShop::PRODUCT): Product
    {
        return Product::query()->withoutGlobalScopes()->findOrFail($id);
    }

    /** @return Collection<int, object> what the audit log keeps of one kind of act, the first first */
    protected function trailOf(string $action): Collection
    {
        return DB::table('audit_logs')->where('action', $action)->orderBy('id')->get()->map(static fn (object $line): object => (object) [
            'by' => (int) $line->actor_id, 'at' => $line->created_at, 'before' => json_decode((string) $line->before, true), 'after' => json_decode((string) $line->after, true),
        ]);
    }
}
