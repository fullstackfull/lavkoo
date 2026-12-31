<?php

namespace Tests\Feature\Orders;

use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Models\Admin;
use App\Models\Order;
use App\Models\OrderStaffNote;
use App\Services\Orders\NotesOfTheStaff;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffReportWorld;
use Tests\TestCase;

/** The staff write on an order for each other, and the list can be narrowed to the orders nobody has confirmed by phone yet. */
final class WhatTheStaffWriteOnAnOrderTest extends TestCase
{
    use BuildsStaffReportWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildStaffReportTables();
        Schema::dropIfExists('order_staff_notes');
        (require database_path('migrations/2027_05_10_100000_let_the_staff_write_notes_on_an_order.php'))->up();
        $this->insertStaffProduct(id: 1, country: 'SA');
        $this->insertStaffOrder(id: 101, products: [1]);
        $this->insertStaffOrder(id: 102, products: [1]);
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'name' => 'Layan', 'admin_role_id' => 1, 'status' => 1]), 'admin');
    }

    public function test_a_note_keeps_who_wrote_it(): void
    {
        $this->post(route('admin.orders.staff-note'), ['order_id' => 101, 'kind' => 'note', 'note' => 'Call after five'])->assertRedirect();

        $note = app(NotesOfTheStaff::class)->of(orderId: 101)->sole();
        $this->assertSame(['note', 'Call after five', 1, 'Layan'], [$note->kind, $note->note, $note->admin_id, $note->admin_name]);
        $this->assertStringNotContainsString('Call after five', (string) json_encode(Order::with('details')->find(101)));
    }

    public function test_a_note_says_something_and_is_of_an_order_that_is_there(): void
    {
        $this->postJson(route('admin.orders.staff-note'), ['order_id' => 101, 'kind' => 'note'])->assertStatus(422);
        $this->postJson(route('admin.orders.staff-note'), ['order_id' => 999, 'kind' => 'no_answer'])->assertNotFound();
        $this->assertSame(0, OrderStaffNote::count());
    }

    public function test_the_list_is_narrowed_to_those_confirmed_or_not_yet(): void
    {
        foreach (['confirmed_by_phone', 'no_answer'] as $kind) {
            $this->post(route('admin.orders.staff-note'), ['order_id' => 101, 'kind' => $kind]);
        }
        $listed = fn (?string $asked): array => app(OrderRepositoryInterface::class)->getListWhereIn(orderBy: ['id' => 'asc'], filters: ['by_phone' => $asked], dataLimit: 'all')->pluck('id')->all();

        $this->assertSame([101], $listed('confirmed_by_phone'));
        $this->assertSame([102], $listed('not_confirmed'));
        $this->assertSame([101, 102], $listed(null));
        $this->assertSame([101 => 'confirmed_by_phone'], app(NotesOfTheStaff::class)->callsOf(orderIds: [101, 102])->all());
    }
}
