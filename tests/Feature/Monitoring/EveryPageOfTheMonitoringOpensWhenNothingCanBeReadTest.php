<?php

namespace Tests\Feature\Monitoring;

use App\Models\Admin;
use App\Services\Monitoring\MonitoringNavigation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/** The monitoring is read when something is wrong. Where its own tables cannot be read, each of its pages opens and says so. */
final class EveryPageOfTheMonitoringOpensWhenNothingCanBeReadTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        // Of the installation's own `products`, read by the page of the search index; no migration of the repository adds it.
        Schema::table('products', static fn (Blueprint $table) => $table->integer('variant_product')->nullable());
        View::share('errors', new ViewErrorBag());
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1, 'status' => 1, 'name' => 'Owner']), 'admin')->withoutMiddleware();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_every_page_answers(): void
    {
        $fallen = [];
        foreach (array_keys(MonitoringNavigation::sections()) as $section) {
            $answer = $this->get("/admin/monitoring/{$section}");
            if ($answer->getStatusCode() !== 200) {
                $why = $answer->exception;
                while ($why?->getPrevious() !== null) {
                    $why = $why->getPrevious();
                }
                $fallen[] = "{$section}: {$answer->getStatusCode()} " . $why?->getMessage() . ' ' . basename((string) $why?->getFile()) . ':' . $why?->getLine();
            }
        }

        $this->assertSame([], $fallen);
    }
}
