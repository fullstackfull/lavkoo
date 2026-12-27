<?php

namespace Tests\Feature\Storefront;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AnAnswerSentBackToAScreenIsShownThereTest extends TestCase
{
    private const SHOP = 'resources/themes/default/layouts/front-end/partials/_session-answer.blade.php';

    private const PANEL = 'resources/views/admin-views/partials/_session-answer.blade.php';

    #[DataProvider('kinds')]
    public function test_the_shop_shows_the_answer_once_and_as_text(string $kind): void
    {
        session()->flash($kind, 'Not <b>open</b> yet');

        $shown = view()->file(base_path(self::SHOP))->render();

        $this->assertStringContainsString("toastr.{$kind}(", $shown);
        $this->assertStringNotContainsString('<b>open', $shown);

        session()->put('toastr::messages', [['type' => $kind, 'title' => null, 'message' => 'Not <b>open</b> yet', 'options' => []]]);

        $this->assertStringNotContainsString('toastr.', view()->file(base_path(self::SHOP))->render());
    }

    #[DataProvider('kinds')]
    public function test_the_panel_shows_the_answer(string $kind): void
    {
        session()->flash($kind, 'You may not <b>do</b> this');

        $this->assertStringContainsString('You may not &lt;b&gt;do&lt;/b&gt; this', view()->file(base_path(self::PANEL))->render());
    }

    public static function kinds(): array
    {
        return ['done' => ['success'], 'refused' => ['error']];
    }

    #[DataProvider('screens')]
    public function test_the_screen_an_answer_is_sent_to_asks_for_it(string $view, string $partial): void
    {
        $this->assertStringContainsString("@include('{$partial}')", file_get_contents(base_path($view)));
    }

    public static function screens(): array
    {
        $panel = array_map(
            static fn (string $screen): array => ["resources/views/admin-views/{$screen}.blade.php", 'admin-views.partials._session-answer'],
            ['analytics/index', 'telemetry/developer', 'shipping/cross-border-pairs', 'shipping/destination-permissions'],
        );

        return [...$panel, ['resources/themes/default/layouts/front-end/app.blade.php', 'layouts.front-end.partials._session-answer']];
    }
}
