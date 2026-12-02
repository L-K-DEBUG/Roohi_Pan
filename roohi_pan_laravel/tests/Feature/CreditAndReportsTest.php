<?php

use App\Models\Item;
use App\Models\Order;
use App\Models\User;

test('credit can be settled and completed orders appear in reports', function () {
    $user = User::factory()->create(['role' => 'employee']);
    $item = Item::create([
        'name' => 'Vanilla Faluda',
        'category' => 'FALUDA',
        'price' => 400,
        'stock' => 10,
    ]);
    $order = Order::create([
        'user_id' => $user->id,
        'order_type' => 'Dine-in',
        'customer_name' => 'Customer',
        'total_amount' => 800,
        'payment_status' => 'unpaid',
        'status' => 'completed',
    ]);
    $order->items()->create([
        'item_id' => $item->id,
        'quantity' => 2,
        'price' => 400,
    ]);
    $cancelledOrder = Order::create([
        'user_id' => $user->id,
        'order_type' => 'Delivery',
        'customer_name' => 'Cancelled customer',
        'total_amount' => 3600,
        'payment_status' => 'paid',
        'status' => 'cancelled',
    ]);
    $cancelledOrder->items()->create([
        'item_id' => $item->id,
        'quantity' => 9,
        'price' => 400,
    ]);

    $report = $this->actingAs($user)
        ->get(route('reports.index', ['filter' => 'today']));
    $report
        ->assertOk()
        ->assertSee('KSh 800')
        ->assertSee('Vanilla Faluda');
    $report->assertViewHas('orderCounts', [
        'completed' => 1,
        'cancelled' => 1,
    ]);
    $report->assertViewHas('mostUsed', fn ($items) => $items->count() === 1
        && (int) $items->first()->total_qty === 2);

    $this->get(route('credit.index'))
        ->assertOk()
        ->assertSee('Customer')
        ->assertSee('KSh 800')
        ->assertSee('Cash')
        ->assertSee('M-Pesa');

    expect($order->payment_method)->toBeNull();
    $this->post(route('credit.settle', $order), ['payment_method' => 'mpesa'])
        ->assertRedirect(route('credit.index'));
    $this->assertSame('paid', $order->fresh()->payment_status);
    $this->assertSame('mpesa', $order->fresh()->payment_method);

    $this->get(route('orders.receipt', $order))
        ->assertOk()
        ->assertSee('Payment method: M-Pesa');

    $this->get(route('reports.index', ['filter' => 'today']))
        ->assertOk()
        ->assertSee('Payment method')
        ->assertSee('M-Pesa');
});
