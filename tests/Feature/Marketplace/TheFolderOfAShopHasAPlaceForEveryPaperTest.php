<?php

namespace Tests\Feature\Marketplace;

use App\Services\Marketplace\VerificationFolders;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\TestCase;

/**
 * The papers of the shops lie in one folder for each shop: the shop that waits longest for an answer is on top, every asked-for kind has a place although nothing
 * was sent for it, and what was sent before lies under the last of its kind, where it can still be answered.
 */
class TheFolderOfAShopHasAPlaceForEveryPaperTest extends TestCase
{
    use BuildsStaffScopeWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffProductTables();
        Schema::dropIfExists('seller_verification_documents');
        Schema::create('seller_verification_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->string('document_type', 60);
            $table->string('status', 24)->default('pending');
            $table->string('country', 2)->nullable();
            $table->date('expires_at')->nullable();
            $table->timestamps();
        });
        foreach ([[1, 'identity', 'approved'], [2, 'identity', 'rejected'], [2, 'identity', 'pending'], [3, 'identity', 'pending'], [3, 'tax_certificate', 'approved']] as [$seller, $type, $status]) {
            DB::table('seller_verification_documents')->insert(['seller_id' => $seller, 'document_type' => $type, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('seller_verification_documents');

        parent::tearDown();
    }

    public function test_the_shop_that_waits_longest_lies_on_top_and_a_state_finds_the_folders_that_hold_it(): void
    {
        $sellersOf = static fn (?string $status): array => collect(app(VerificationFolders::class)->page(status: $status)->items())->pluck('seller_id')->all();

        $this->assertSame([2, 3, 1], $sellersOf(null));
        $this->assertSame([2], $sellersOf('rejected'));
        $this->assertSame([], $sellersOf('expired'));
    }

    public function test_every_kind_has_its_place_also_the_one_nothing_was_sent_for(): void
    {
        $folder = app(VerificationFolders::class)->page(status: null)->items()[1];

        $this->assertSame([['identity', true, 1], ['business_license', true, 0], ['tax_certificate', false, 1]], array_map(
            static fn (array $place): array => [$place['type'], $place['asked'], $place['papers']->count()],
            $folder->places,
        ));
        $this->assertSame(['' => 'pending'], $folder->standing);
    }

    public function test_an_earlier_paper_lies_under_the_last_one(): void
    {
        $papers = app(VerificationFolders::class)->page(status: null)->items()[0]->places[0]['papers'];

        $this->assertSame(['pending', 'rejected'], $papers->pluck('status')->all());
    }
}
