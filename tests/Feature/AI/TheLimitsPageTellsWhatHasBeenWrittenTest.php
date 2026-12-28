<?php

namespace Tests\Feature\AI;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AI\app\Http\Controllers\Admin\AISettingController;
use Tests\TestCase;

/** The page that sets how much a seller may have written shows how much has been written: all of it, and the most of one account. */
class TheLimitsPageTellsWhatHasBeenWrittenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['ai_settings', 'ai_setting_logs'] as $table) {
            Schema::dropIfExists($table);
            Artisan::call('migrate', ['--path' => "Modules/AI/database/migrations/{$this->migrationOf($table)}", '--force' => true]);
        }
    }

    protected function tearDown(): void
    {
        foreach (['ai_settings', 'ai_setting_logs'] as $table) {
            Schema::dropIfExists($table);
            DB::table('migrations')->where('migration', basename($this->migrationOf($table), '.php'))->delete();
        }
        parent::tearDown();
    }

    public function test_it_tells_the_sum_and_the_most_of_one_account(): void
    {
        DB::table('ai_setting_logs')->insert([
            ['seller_id' => 4, 'total_generated_count' => 12, 'total_image_generated_count' => 0],
            ['seller_id' => 9, 'total_generated_count' => 5, 'total_image_generated_count' => 3],
        ]);

        $this->assertEquals(['words' => ['all' => 17, 'most' => 12], 'pictures' => ['all' => 3, 'most' => 3]], $this->used());
    }

    public function test_where_nothing_has_been_written_it_invents_no_figure(): void
    {
        $this->assertSame(['words' => ['all' => null, 'most' => null], 'pictures' => ['all' => null, 'most' => null]], $this->used());
    }

    private function used(): array
    {
        return app(AISettingController::class)->getVendorUsagesLimitView()->getData()['used'];
    }

    private function migrationOf(string $table): string
    {
        return basename(glob(base_path("Modules/AI/database/migrations/*_create_{$table}_table.php"))[0]);
    }
}
