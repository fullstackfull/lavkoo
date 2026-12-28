<?php

namespace Tests\Unit\Http;

use App\Models\Order;
use App\Models\Product;
use App\Services\Panel\OrderOfAList;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A list is put in order by the name of a column. The address may only choose among what the page offers. */
class OrderOfAListTest extends TestCase
{
    private const COLUMNS = [
        'number' => ['orders.id', OrderOfAList::DAYS],
        'amount' => ['order_amount', OrderOfAList::FIGURES],
        'name' => ['f_name', OrderOfAList::NAMES],
        'price' => null,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        session()->put('local', 'en');
    }

    #[DataProvider('whatIsAsked')]
    public function test_a_known_name_orders_by_its_column_and_anything_else_leaves_the_order_of_the_page(mixed $asked, array $orderBy, array $inTheAddress): void
    {
        $order = $this->asked(query: ['sorted' => $asked]);

        $this->assertSame($orderBy, $order->orderBy());
        $this->assertSame($inTheAddress, $order->inTheAddress());
    }

    public static function whatIsAsked(): array
    {
        $byItself = ['id' => 'desc'];

        return [
            'the highest first' => ['-amount', ['order_amount' => 'desc', 'id' => 'desc'], ['sorted' => '-amount']],
            'the lowest first' => ['amount', ['order_amount' => 'asc', 'id' => 'asc'], ['sorted' => 'amount']],
            'the order the page stands in anyway' => ['-number', $byItself, []],
            'nothing' => [null, $byItself, []],
            'a column of the table the page does not offer' => ['customer_id', $byItself, []],
            'a column by its own name' => ['order_amount', $byItself, []],
            'a column that is left out here' => ['-price', $byItself, []],
            'a sentence of the database' => ['amount desc, (select 1)', $byItself, []],
            'a list' => [['amount'], $byItself, []],
            'a number' => ['7', $byItself, []],
        ];
    }

    public function test_a_press_goes_to_the_way_that_is_wanted_first_and_the_next_one_turns_it(): void
    {
        $this->assertSame('-amount', $this->sortedOf($this->asked()->pressed('amount')));
        $this->assertSame('name', $this->sortedOf($this->asked()->pressed('name')));
        $this->assertSame('amount', $this->sortedOf($this->asked(query: ['sorted' => '-amount'])->pressed('amount')));
        $this->assertSame('-amount', $this->sortedOf($this->asked(query: ['sorted' => 'amount'])->pressed('amount')));
        $this->assertSame('number', $this->sortedOf($this->asked()->pressed('number')));
        $this->assertNull($this->sortedOf($this->asked(query: ['sorted' => 'number'])->pressed('number')), 'The order of the page needs no word in the address.');
    }

    public function test_the_third_press_gives_a_list_back_its_own_order_where_no_column_says_it(): void
    {
        $columns = ['amount' => self::COLUMNS['amount']];
        $asked = fn (array $query): OrderOfAList => OrderOfAList::asked(request: $this->visit(query: $query), columns: $columns);

        $this->assertNull($asked([])->column);
        $this->assertSame('-amount', $this->sortedOf($asked([])->pressed('amount')));
        $this->assertSame('amount', $this->sortedOf($asked(['sorted' => '-amount'])->pressed('amount')));
        $this->assertNull($this->sortedOf($asked(['sorted' => 'amount'])->pressed('amount')));
        $this->assertSame('The usual order', $asked(['sorted' => 'amount'])->wordsOfTheNext('amount'));
        $this->assertSame(['The usual order', 'Amount: Highest first', 'Amount: Lowest first'], array_column($asked([])->ways(names: ['amount' => 'Amount', 'number' => 'Number']), 'says'));
    }

    public function test_the_address_keeps_what_the_list_is_narrowed_to_and_forgets_the_page(): void
    {
        $order = $this->asked(query: ['payment_status' => ['paid'], 'searchValue' => 'oud', 'page' => 3, 'sorted' => 'amount']);
        parse_str((string) parse_url($order->pressed('name'), PHP_URL_QUERY), $kept);

        $this->assertSame(['payment_status' => ['paid'], 'searchValue' => 'oud', 'sorted' => 'name'], $kept);
    }

    public function test_the_head_of_a_column_says_what_it_does_and_a_column_that_is_left_out_is_a_head_like_the_others(): void
    {
        $order = $this->asked(query: ['sorted' => 'amount']);
        $head = fn (string $by): string => (string) $this->blade('<x-k.sort :order="$order" :by="$by" class="k-table__num">Word</x-k.sort>', ['order' => $order, 'by' => $by]);

        $this->assertStringContainsString('aria-sort="ascending"', $head('amount'));
        $this->assertStringContainsString('title="Highest first"', $head('amount'));
        $this->assertStringContainsString('aria-sort="none"', $head('name'));
        $this->assertStringNotContainsString('<a', $head('price'));
        $this->assertStringNotContainsString('aria-sort', $head('price'));
    }

    public function test_one_field_offers_the_same_ways_where_the_heads_are_gone(): void
    {
        $field = (string) $this->blade('<x-k.sort-by :order="$order" :names="$names" />', ['order' => $this->asked(query: ['sorted' => '-amount']), 'names' => ['number' => 'Date', 'amount' => 'Amount', 'price' => 'Price']]);

        $this->assertSame(4, substr_count($field, '<option'));
        $this->assertMatchesRegularExpression('/<option[^>]* selected>Amount: Highest first</', $field);
        $this->assertStringNotContainsString('Price', $field);
    }

    public function test_what_ordered_the_list_before_gives_way_to_the_column_that_is_pressed(): void
    {
        $order = OrderOfAList::asked(
            request: $this->visit(query: ['filter_sort_by' => 'oldest', 'searchValue' => 'oud']),
            columns: self::COLUMNS,
            insteadOf: ['filter_sort_by'],
        );

        $this->assertStringEndsWith('?searchValue=oud&sorted=-amount', $order->pressed('amount'));
        $this->assertStringNotContainsString('filter_sort_by', implode(' ', array_column($order->ways(names: ['amount' => 'Amount']), 'address')));
    }

    public function test_what_ends_next_stands_first_at_the_first_press(): void
    {
        $order = OrderOfAList::asked(request: $this->visit(query: []), columns: ['ends' => ['expire_date', OrderOfAList::LAST_DAYS]]);

        $this->assertSame('ends', $this->sortedOf($order->pressed('ends')));
        $this->assertSame('Ending soonest first', $order->wordsOfTheNext('ends'));
    }

    public function test_the_rows_of_a_query_leave_their_own_order_only_when_a_column_is_asked_for(): void
    {
        $rows = fn () => Product::query()->withoutGlobalScopes()->latest('created_at');
        $sold = Order::query()->withoutGlobalScopes()->selectRaw('SUM(qty)');
        $asked = fn (string $sorted): string => OrderOfAList::asked(
            request: $this->visit(query: ['sorted' => $sorted]),
            columns: ['stock' => ['current_stock', OrderOfAList::FIGURES], 'sold' => [$sold, OrderOfAList::FIGURES]],
        )->of(rows: $rows())->toSql();

        $this->assertStringEndsWith('order by "created_at" desc', $this->plain($asked('name')));
        $this->assertStringEndsWith('order by "current_stock" desc, "id" desc', $this->plain($asked('-stock')));
        $this->assertStringEndsWith('order by (select SUM(qty) from "orders") asc, "id" asc', $this->plain($asked('sold')));
    }

    public function test_rows_that_were_read_already_are_put_in_order_by_a_figure_no_table_holds(): void
    {
        $rows = collect([['id' => 1, 'paid' => 5, 'left' => 1], ['id' => 2, 'paid' => 9, 'left' => 8], ['id' => 3, 'paid' => 5, 'left' => 0]]);
        $asked = fn (?string $sorted): array => OrderOfAList::asked(
            request: $this->visit(query: array_filter(['sorted' => $sorted])),
            columns: ['paid' => ['paid', OrderOfAList::FIGURES], 'owed' => ['owed', OrderOfAList::FIGURES]],
        )->ofRead(rows: $rows, figures: ['owed' => static fn (array $row): int => $row['paid'] - $row['left']])->pluck('id')->all();

        $this->assertSame([1, 2, 3], $asked(null));
        $this->assertSame([2, 1, 3], $asked('-paid'), 'rows that are alike keep the order they came in');
        $this->assertSame([3, 1, 2], $asked('-owed'));
    }

    private function plain(string $sql): string
    {
        return str_replace('`', '"', $sql);
    }

    private function asked(array $query = []): OrderOfAList
    {
        return OrderOfAList::asked(request: $this->visit(query: $query), columns: self::COLUMNS, byItself: '-number');
    }

    private function visit(array $query): Request
    {
        $request = Request::create(uri: 'http://localhost/admin/orders/list/all', parameters: $query);
        $this->app->instance('request', $request);

        return $request;
    }

    private function sortedOf(string $address): ?string
    {
        parse_str((string) parse_url($address, PHP_URL_QUERY), $query);

        return $query['sorted'] ?? null;
    }
}
