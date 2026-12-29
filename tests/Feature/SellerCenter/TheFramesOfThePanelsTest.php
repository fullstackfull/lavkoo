<?php

namespace Tests\Feature\SellerCenter;

use App\Models\Order;
use App\Services\SellerCenter\Navigation;
use DOMDocument;
use DOMXPath;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/** What every screen of its kind stands in: the door a person signs in at, the pages of a list and the foot of a printed paper. */
class TheFramesOfThePanelsTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        foreach (['company_name' => 'The Shop', 'company_phone' => '+966500000001', 'company_email' => 'shop@example.test', 'recaptcha' => json_encode(['status' => 0])] as $type => $value) {
            DB::table('business_settings')->where('type', $type)->delete();
            DB::table('business_settings')->insert(['type' => $type, 'value' => $value]);
        }
        cache()->flush();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{string, string}> */
    public static function doors(): array
    {
        return ['the operator' => ['login/admin', 'k-theme'], 'a shop' => ['vendor/auth/login', '6v_vendor_v2_theme']];
    }

    #[DataProvider('doors')]
    public function test_the_door_of_a_panel_holds_its_form_and_reads_the_look_chosen_inside(string $address, string $look): void
    {
        $door = $this->pageOf((string) $this->get($address)->assertOk()->getContent());

        $this->assertSame(1, $door->query('//main[contains(@class,"k-entry__frame")]//form//input[@type="password"]')->length);
        $this->assertNotSame('', trim($door->query('//main//h1')->item(0)->textContent));
        $this->assertStringContainsString('The Shop', $door->query('//p[contains(@class,"k-entry__foot")]')->item(0)->textContent);
        $this->assertSame(1, $door->query("//script[contains(text(),\"{$look}\")]")->length);
        $this->assertSame('noindex', trim(explode(',', $door->query('//meta[@name="robots"]')->item(0)->getAttribute('content'))[1]));
    }

    public function test_the_pages_of_a_list_keep_what_was_asked_and_stop_at_both_ends(): void
    {
        $this->get('/?status=pending&page=2&size=25');
        $numbers = fn (int $page): DOMXPath => $this->pageOf($this->blade('<x-sc.pager :paginator="$rows"/>', [
            'rows' => (new LengthAwarePaginator(items: range(1, 25), total: 60, perPage: 25, currentPage: $page, options: ['path' => 'http://localhost/vendor/orders']))->appends(['status' => 'pending']),
        ]));

        $pageOf = fn (int $page): string => "http://localhost/vendor/orders?status=pending&page={$page}";
        $middle = $numbers(2);
        $this->assertSame([$pageOf(1), $pageOf(1), $pageOf(3), $pageOf(3)], $this->linksOf($middle));
        $this->assertSame(['status' => 'pending'], $this->hiddenOf($middle));
        $this->assertSame('25', $middle->query('//select[@name="size"]/option[@selected]')->item(0)->getAttribute('value'));
        $this->assertStringContainsString('60', $middle->query('//span[contains(@class,"k-pager__info")]')->item(0)->textContent);

        $this->assertSame([$pageOf(2), $pageOf(3), $pageOf(2)], $this->linksOf($numbers(1)));
        $this->assertSame([$pageOf(2), $pageOf(1), $pageOf(2)], $this->linksOf($numbers(3)));
        $this->assertSame('', trim((string) $this->blade('<x-sc.pager :paginator="$rows"/>', ['rows' => Order::query()->where('id', 0)->paginate(25)])));
    }

    public function test_a_view_that_stands_in_the_menu_lights_its_own_line_and_any_other_the_list(): void
    {
        $menu = [['key' => 'orders', 'items' => [
            ['key' => 'all', 'href' => 'http://localhost/vendor/orders'],
            ['key' => 'late', 'href' => 'http://localhost/vendor/orders?view=late', 'params' => ['view' => 'late']],
        ]]];
        $lit = static fn (string $path, array $asked): ?string => Navigation::active($path, $menu, $asked)['item'];

        $this->assertSame('all', $lit('vendor/orders', []));
        $this->assertSame('late', $lit('vendor/orders', ['view' => 'late', 'page' => '2']));
        $this->assertSame('all', $lit('vendor/orders', ['view' => 'cod', 'status' => ['pending']]));
        $this->assertSame('all', $lit('vendor/orders/129904', []));
        $this->assertNull($lit('vendor/products', []));
    }

    public function test_the_foot_of_a_paper_says_whose_it_is_and_which_page(): void
    {
        $foot = $this->pageOf($this->blade('<x-paper.foot-table/>'))->query('//td');

        $this->assertStringContainsString(date('Y') . ' The Shop', $foot->item(0)->textContent);
        $this->assertStringContainsString('+966500000001', $foot->item(1)->textContent);
        $this->assertStringContainsString('shop@example.test', $foot->item(1)->textContent);
        $this->assertSame('{PAGENO} / {nbpg}', trim($foot->item(2)->textContent));
    }

    private function pageOf(string $html): DOMXPath
    {
        $page = new DOMDocument();
        @$page->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return new DOMXPath($page);
    }

    /** @return list<string> */
    private function linksOf(DOMXPath $pager): array
    {
        return array_map(static fn ($link): string => $link->getAttribute('href'), iterator_to_array($pager->query('//a'), false));
    }

    /** @return array<string, string> */
    private function hiddenOf(DOMXPath $pager): array
    {
        $kept = [];
        foreach ($pager->query('//input[@type="hidden"]') as $field) {
            $kept[$field->getAttribute('name')] = $field->getAttribute('value');
        }

        return $kept;
    }
}
