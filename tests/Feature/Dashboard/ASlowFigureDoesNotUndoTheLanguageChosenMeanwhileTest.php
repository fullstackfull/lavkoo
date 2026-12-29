<?php

namespace Tests\Feature\Dashboard;

use App\Http\Middleware\LeavesTheSessionAsItStands;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Tests\TestCase;

/**
 * The dashboard asks for its figures after it stands, and counting them takes a while. Somebody who chooses another language in that time must keep it, although the
 * request that counts began with the language before.
 */
class ASlowFigureDoesNotUndoTheLanguageChosenMeanwhileTest extends TestCase
{
    public function test_what_was_chosen_while_the_figure_was_counted_stands(): void
    {
        $this->assertSame('en', $this->languageAfterASlowAnswer(middleware: [LeavesTheSessionAsItStands::class]));
    }

    public function test_without_it_the_language_before_comes_back(): void
    {
        $this->assertSame('sa', $this->languageAfterASlowAnswer(middleware: []));
    }

    public function test_the_three_figures_of_the_dashboard_have_it(): void
    {
        foreach (['admin.dashboard.sales', 'admin.dashboard.goods', 'admin.dashboard.earnings'] as $name) {
            $this->assertContains(LeavesTheSessionAsItStands::class, Route::getRoutes()->getByName($name)->gatherMiddleware(), $name);
        }
    }

    /** @param list<class-string> $middleware */
    private function languageAfterASlowAnswer(array $middleware): string
    {
        $id = str_repeat('a', 40);
        $handler = new ArraySessionHandler(minutes: 10);
        $handler->write($id, serialize(['_token' => 'token', 'local' => 'sa']));
        Session::extend('kept', static fn (): ArraySessionHandler => $handler);
        config(['session.driver' => 'kept', 'session.lottery' => [0, 100]]);
        Session::forgetDrivers();
        Route::middleware([StartSession::class, ...$middleware])->get('a-slow-figure', static function () use ($handler, $id): string {
            $handler->write($id, serialize(['_token' => 'token', 'local' => 'en']));

            return 'counted';
        });

        $this->withUnencryptedCookie(config('session.cookie'), $id)->get('a-slow-figure')->assertOk();

        return unserialize($handler->read($id), ['allowed_classes' => false])['local'];
    }
}
