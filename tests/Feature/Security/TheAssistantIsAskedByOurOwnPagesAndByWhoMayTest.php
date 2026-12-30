<?php

namespace Tests\Feature\Security;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** Every text the assistant writes costs the shop money: an employee needs the permission of the goods for it, and a page of another site cannot ask for one. */
class TheAssistantIsAskedByOurOwnPagesAndByWhoMayTest extends TestCase
{
    use SetsAnOperatingRule;

    public function test_an_employee_needs_a_permission_for_every_help_of_the_assistant(): void
    {
        $open = array_filter($this->addressesOfTheAssistant(panel: 'admin'), static fn (RoutingRoute $route): bool => !preg_grep('/^module:/', $route->gatherMiddleware()));

        $this->assertSame([], array_values(array_map(static fn (RoutingRoute $route): string => $route->uri(), $open)));
    }

    #[DataProvider('panels')]
    public function test_the_pages_ask_by_post_and_a_page_that_was_open_before_still_asks_as_it_did(string $panel): void
    {
        $addresses = $this->addressesOfTheAssistant(panel: $panel);

        $this->assertNotEmpty($addresses);
        foreach ($addresses as $route) {
            $this->assertContains('POST', $route->methods(), $route->uri());
        }
    }

    #[DataProvider('panels')]
    public function test_a_page_of_another_site_cannot_have_a_text_written(string $panel): void
    {
        $this->operatingRule(key: 'company_name', value: 'A shop');

        foreach ($this->addressesOfTheAssistant(panel: $panel) as $route) {
            if (in_array('GET', $route->methods(), true)) {
                $this->get('/' . $route->uri() . '?name=Lamp', ['Sec-Fetch-Site' => 'cross-site'])->assertForbidden();
            }
        }
    }

    public static function panels(): array
    {
        return ['the admin panel' => ['admin'], 'the panel of a seller' => ['vendor'], 'the auctions of a customer' => ['customer']];
    }

    /** The scripts of the panels ask with the token of the page. */
    public function test_no_script_asks_for_a_text_by_get(): void
    {
        foreach ([...glob(public_path('assets/backend/*/js/AI/*/*.js')), ...glob(public_path('assets/customer/js/ai/auction/*.js'))] as $script) {
            $this->assertDoesNotMatchRegularExpression("/(type|method): 'GET'/", file_get_contents($script), $script);
        }
    }

    /** @return list<RoutingRoute> */
    private function addressesOfTheAssistant(string $panel): array
    {
        return array_values(array_filter(
            iterator_to_array(Route::getRoutes()),
            static fn (RoutingRoute $route): bool => preg_match('~^' . $panel . '/(auction/product|product|blog)/([a-z-]+-auto-fill|generate-title-suggestions)$~', $route->uri()) === 1,
        ));
    }
}
