<?php

use App\Models\Order;
use App\Models\Inventory;
use App\Models\User;

test('owner can remove a staff member and keep their order history', function () {
    $owner = User::factory()->create(['role' => 'owner']);
    $employee = User::factory()->create(['role' => 'employee']);
    $order = Order::create([
        'user_id' => $employee->id,
        'order_type' => 'Dine-in',
        'customer_name' => 'Customer',
        'total_amount' => 500,
        'payment_status' => 'paid',
        'status' => 'completed',
    ]);

    $this->actingAs($owner)
        ->delete(route('staff.destroy', $employee))
        ->assertRedirect(route('staff.index'))
        ->assertSessionHas('status', 'Staff member removed. Their order history has been preserved.');

    $this->assertDatabaseMissing('users', ['id' => $employee->id]);
    $this->assertDatabaseHas('orders', ['id' => $order->id, 'user_id' => null]);

    $this->get(route('reports.index'))
        ->assertOk()
        ->assertSee('Removed user');
});

test('owner cannot delete their own account', function () {
    $owner = User::factory()->create(['role' => 'owner']);

    $this->actingAs($owner)
        ->delete(route('staff.destroy', $owner))
        ->assertForbidden();
    $this->assertDatabaseHas('users', ['id' => $owner->id]);
});

test('staff page does not display the low-stock alert', function () {
    $owner = User::factory()->create(['role' => 'owner']);
    Inventory::create(['item_name' => 'Chicken', 'quantity' => 0]);

    $this->actingAs($owner)
        ->get(route('staff.index'))
        ->assertOk()
        ->assertDontSee('Stock running low')
        ->assertDontSee('Low stock notice');
});
