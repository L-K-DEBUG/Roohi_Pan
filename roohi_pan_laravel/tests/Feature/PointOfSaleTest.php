<?php

use App\Models\Inventory;
use App\Models\Item;
use App\Models\Order;
use App\Models\User;

test('employees can place, print, and cancel an order', function () {
    $user = User::factory()->create(['role' => 'employee']);
    $item = Item::create([
        'name' => 'Chapati',
        'category' => 'SNACKS',
        'price' => 30,
        'stock' => 5,
    ]);
    $inventory = Inventory::create(['item_name' => 'Chapati', 'quantity' => 10]);

    $this->actingAs($user)
        ->get(route('pos.index'))
        ->assertOk()
        ->assertSee('Chapati');

    $response = $this->post(route('orders.store'), [
        'order_type' => 'Dine-in',
        'order_taker' => 'Amina',
        'customer_name' => 'Walk-up',
        'payment_status' => 'unpaid',
        'cart' => [
            ['id' => $item->id, 'quantity' => 2],
        ],
    ]);

    $response->assertSessionHasNoErrors();
    $order = Order::query()->firstOrFail();
    $response->assertRedirect(route('orders.receipt', $order));
    $this->assertSame('60.00', $order->total_amount);
    $this->assertSame('Amina', $order->order_taker);
    $this->assertSame($user->id, $order->user_id);
    $this->assertSame(3, $item->fresh()->stock);
    $this->assertSame('8.00', $inventory->fresh()->quantity);
    $this->get(route('orders.receipt', $order))
        ->assertOk()
        ->assertSee('UNPAID - CREDIT')
        ->assertSee('Order taken by: Amina')
        ->assertSee('Order Complete')
        ->assertDontSee('Back to POS');

    $this->get(route('reports.index'))
        ->assertOk()
        ->assertSee('Amina');

    $this->post(route('orders.cancel', $order))->assertRedirect(route('pos.index'));
    $this->assertSame('cancelled', $order->fresh()->status);
    $this->assertSame(5, $item->fresh()->stock);
    $this->assertSame('10.00', $inventory->fresh()->quantity);
});

test('an order cannot exceed available menu stock', function () {
    $user = User::factory()->create();
    $item = Item::create([
        'name' => 'Limited item',
        'category' => 'SNACKS',
        'price' => 30,
        'stock' => 1,
    ]);

    $this->actingAs($user)
        ->post(route('orders.store'), [
            'order_type' => 'Dine-in',
            'order_taker' => 'Amina',
            'customer_name' => 'Walk-up',
            'payment_status' => 'paid',
            'payment_method' => 'cash',
            'cart' => [['id' => $item->id, 'quantity' => 2]],
        ])
        ->assertSessionHasErrors('cart');

    $this->assertDatabaseCount('orders', 0);
    $this->assertSame(1, $item->fresh()->stock);
});

test('paid orders require a cash or M-Pesa payment method', function () {
    $user = User::factory()->create(['role' => 'employee']);
    $item = Item::create([
        'name' => 'Vanilla Faluda',
        'category' => 'FALUDA',
        'price' => 400,
        'stock' => 10,
    ]);

    $this->actingAs($user)
        ->post(route('orders.store'), [
            'order_type' => 'Dine-in',
            'order_taker' => 'Amina',
            'customer_name' => 'Customer',
            'payment_status' => 'paid',
            'cart' => [['id' => $item->id, 'quantity' => 1]],
        ])
        ->assertSessionHasErrors('payment_method');

    $this->assertDatabaseCount('orders', 0);
    $this->assertSame(10, $item->fresh()->stock);
});

test('orders require the name of the person who took the order', function () {
    $user = User::factory()->create(['role' => 'employee']);
    $item = Item::create([
        'name' => 'Chapati',
        'category' => 'SNACKS',
        'price' => 30,
        'stock' => 5,
    ]);

    $this->actingAs($user)
        ->post(route('orders.store'), [
            'order_type' => 'Dine-in',
            'customer_name' => 'Customer',
            'payment_status' => 'paid',
            'payment_method' => 'cash',
            'cart' => [['id' => $item->id, 'quantity' => 1]],
        ])
        ->assertSessionHasErrors('order_taker');

    $this->assertDatabaseCount('orders', 0);
    $this->assertSame(5, $item->fresh()->stock);
});

test('owners and employees see item-specific low-stock warnings', function () {
    $thresholds = [
        'Chicken Nuggets' => 10,
        'Fish Fingers' => 12,
        'Chicken' => 2,
        'Drumsticks' => 6,
        'Ice Lolly' => 5,
        'Chapati' => 6,
        'Wings' => 6,
        'Mandazi' => 7,
        'Sausage' => 6,
        'Mutton Samosa' => 8,
        'Veg Samosa' => 6,
        'Daal Bhajia' => 7,
    ];

    foreach ($thresholds as $itemName => $threshold) {
        Inventory::create(['item_name' => $itemName, 'quantity' => $threshold]);
    }

    Item::create([
        'name' => 'Coke (Can)',
        'category' => 'SOFT DRINKS (CAN)',
        'price' => 50,
        'stock' => 10,
    ]);
    Item::create([
        'name' => 'Coca-Cola (Bottle)',
        'category' => 'SOFT DRINKS (BOTTLE)',
        'price' => 100,
        'stock' => 0,
    ]);
    Inventory::create(['item_name' => 'Coke (Can)', 'quantity' => 4]);
    Inventory::create(['item_name' => 'Coca-Cola (Bottle)', 'quantity' => 5]);

    foreach (['owner', 'employee'] as $role) {
        $response = $this->actingAs(User::factory()->create(['role' => $role]))
            ->get(route('pos.index'))
            ->assertOk()
            ->assertSee('Stock running low')
            ->assertSee('Please restock these items soon.')
            ->assertSee('Coke (Can)')
            ->assertSee('4 remaining')
            ->assertDontSee('alert at')
            ->assertDontSee('Coca-Cola (Bottle)');

        foreach ($thresholds as $itemName => $threshold) {
            $response->assertSee($itemName)
                ->assertSee("{$threshold} remaining");
        }

        $this->get(route('credit.index'))
            ->assertOk()
            ->assertDontSee('Stock running low');
    }
});

test('placing an order shows a low-stock warning for the remaining inventory', function () {
    $user = User::factory()->create(['role' => 'employee']);
    $item = Item::create([
        'name' => 'Fried Wings',
        'category' => 'WINGS',
        'price' => 100,
        'stock' => 5,
    ]);
    Inventory::create(['item_name' => 'Wings', 'quantity' => 12]);

    $response = $this->actingAs($user)->post(route('orders.store'), [
        'order_type' => 'Dine-in',
        'order_taker' => 'Amina',
        'customer_name' => 'Customer',
        'payment_status' => 'paid',
        'payment_method' => 'mpesa',
        'cart' => [['id' => $item->id, 'quantity' => 1]],
    ]);

    $response->assertSessionHasNoErrors();
    $order = Order::query()->firstOrFail();
    expect($order->payment_method)->toBe('mpesa');
    $response->assertRedirect(route('orders.receipt', $order));
    $this->get(route('orders.receipt', $order))
        ->assertOk()
        ->assertSee('Payment method: M-Pesa')
        ->assertSee('Wings')
        ->assertDontSee('Stock running low')
        ->assertDontSee('Please restock these items soon.');
});

test('orders are rejected when recipe inventory is zero or insufficient', function () {
    $user = User::factory()->create(['role' => 'employee']);
    $item = Item::create([
        'name' => 'Fried Wings',
        'category' => 'WINGS',
        'price' => 100,
        'stock' => 5,
    ]);
    $inventory = Inventory::create(['item_name' => 'Wings', 'quantity' => 0]);

    foreach ([0, 5] as $availableQuantity) {
        $inventory->update(['quantity' => $availableQuantity]);

        $this->actingAs($user)
            ->post(route('orders.store'), [
                'order_type' => 'Dine-in',
                'order_taker' => 'Amina',
                'customer_name' => 'Customer',
                'payment_status' => 'paid',
                'payment_method' => 'cash',
                'cart' => [['id' => $item->id, 'quantity' => 1]],
            ])
            ->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('orders', 0);
        expect((float) $inventory->fresh()->quantity)->toBe((float) $availableQuantity);
        expect($item->fresh()->stock)->toBe(5);
    }
});

test('legacy chicken portion balances are combined into chicken inventory', function () {
    Inventory::create(['item_name' => 'Chicken', 'quantity' => 2]);
    Inventory::create(['item_name' => 'Possin Chicken Portions', 'quantity' => 3]);
    Inventory::create(['item_name' => 'Fried Chicken Portions', 'quantity' => 2.5]);

    $migration = require database_path('migrations/2026_11_21_100000_consolidate_chicken_inventory.php');
    $migration->up();

    expect((float) Inventory::where('item_name', 'Chicken')->value('quantity'))->toBe(7.5);
    $this->assertDatabaseMissing('inventory', ['item_name' => 'Possin Chicken Portions']);
    $this->assertDatabaseMissing('inventory', ['item_name' => 'Fried Chicken Portions']);
});

test('only owners can use staff and inventory management', function () {
    $employee = User::factory()->create(['role' => 'employee']);
    $inventory = Inventory::create(['item_name' => 'Fish', 'quantity' => 5]);

    $this->actingAs($employee)
        ->get(route('inventory.index'))
        ->assertForbidden();

    $this->post(route('inventory.store'), [
        'item_name' => 'Fish',
        'quantity' => 5,
    ])->assertForbidden();

    $this->delete(route('inventory.destroy', $inventory))->assertForbidden();

    $this->actingAs($employee)
        ->get(route('staff.index'))
        ->assertForbidden();
});

test('owners can add and adjust custom inventory items', function () {
    $owner = User::factory()->create(['role' => 'owner']);

    $this->actingAs($owner)
        ->post(route('inventory.store'), [
            'item_name' => 'Fish',
            'quantity' => 8.5,
        ])
        ->assertSessionHas('status', 'Inventory item added.');

    $fish = Inventory::where('item_name', 'Fish')->firstOrFail();

    $this->assertDatabaseHas('inventory', [
        'item_name' => 'Fish',
        'quantity' => 8.5,
    ]);

    $this->get(route('inventory.index'))
        ->assertOk()
        ->assertSee('Other Inventory')
        ->assertSee('Fish');

    $this->patch(route('inventory.adjust', $fish), [
        'action' => 'add',
        'quantity' => 1.25,
    ])->assertRedirect(route('inventory.index').'#inventory-item-'.$fish->id);

    expect((float) $fish->fresh()->quantity)->toBe(9.75);
});

test('owners can add priced inventory items for sale and remove them without losing order history', function () {
    $owner = User::factory()->create(['role' => 'owner']);

    $this->actingAs($owner)
        ->post(route('inventory.store'), [
            'item_name' => 'Fish',
            'quantity' => 2,
            'is_for_sale' => 1,
            'price' => '125.50',
        ])
        ->assertSessionHasNoErrors();

    $fish = Inventory::where('item_name', 'Fish')->firstOrFail();
    $menuItem = Item::where('name', 'Fish')->firstOrFail();

    expect($fish->menu_item_id)->toBe($menuItem->id)
        ->and($menuItem->price)->toBe('125.50')
        ->and($menuItem->stock)->toBe(2);

    $this->get(route('pos.index'))
        ->assertOk()
        ->assertSee('Fish')
        ->assertSee('KSh 126');

    $this->post(route('orders.store'), [
        'order_type' => 'Dine-in',
        'order_taker' => 'Amina',
        'customer_name' => 'Customer',
        'payment_status' => 'paid',
        'payment_method' => 'cash',
        'cart' => [['id' => $menuItem->id, 'quantity' => 1]],
    ])->assertSessionHasNoErrors();

    $order = Order::query()->firstOrFail();
    expect((float) $fish->fresh()->quantity)->toBe(1.0)
        ->and($menuItem->fresh()->stock)->toBe(1);

    $this->get(route('pos.index'))
        ->assertSee('Stock running low')
        ->assertSee('1 remaining');

    $this->delete(route('inventory.destroy', $fish))
        ->assertRedirect(route('inventory.index'))
        ->assertSessionHas('status', 'Inventory item removed.');

    $this->get(route('pos.index'))->assertDontSee('Fish');
    $this->assertDatabaseHas('inventory', [
        'id' => $fish->id,
        'active' => false,
        'quantity' => 0,
    ]);
    $this->assertDatabaseHas('order_items', [
        'order_id' => $order->id,
        'item_id' => $menuItem->id,
    ]);

    $this->post(route('orders.cancel', $order))->assertRedirect(route('pos.index'));
    expect($menuItem->fresh()->stock)->toBe(0);
});

test('owners must provide a price when listing new inventory items for sale', function () {
    $owner = User::factory()->create(['role' => 'owner']);

    $this->actingAs($owner)
        ->post(route('inventory.store'), [
            'item_name' => 'Fish',
            'quantity' => 5,
            'is_for_sale' => 1,
        ])
        ->assertSessionHasErrors('price');

    $this->assertDatabaseMissing('inventory', ['item_name' => 'Fish']);
    $this->assertDatabaseMissing('items', ['name' => 'Fish']);
});

test('owners can manage inventory and open staff management', function () {
    $this->seed(\Database\Seeders\MenuSeeder::class);
    $owner = User::factory()->create(['role' => 'owner']);
    $inventory = Inventory::create(['item_name' => 'Chicken Breast', 'quantity' => 2]);

    $this->actingAs($owner)
        ->get(route('inventory.index'))
        ->assertOk()
        ->assertSee('Chicken Breast')
        ->assertSee('Coke (Can)')
        ->assertSee('Coca-Cola (Bottle)')
        ->assertDontSee('Cooking oil');

    $this->get(route('pos.index'))
        ->assertOk()
        ->assertSee('Fried Drumsticks (3)')
        ->assertSee('Possin Drumsticks (3)')
        ->assertSee('Masala Drumsticks (3)');

    $this->get(route('staff.index'))->assertOk();

    $this->patch(route('inventory.adjust', $inventory), [
        'action' => 'add',
        'quantity' => 0.5,
    ])->assertRedirect(route('inventory.index').'#inventory-item-'.$inventory->id);

    expect((float) $inventory->fresh()->quantity)->toBe(2.5);
});

test('menu orders deduct the configured recipe quantities from measured inventory', function () {
    $user = User::factory()->create(['role' => 'employee']);
    $recipes = [
        ['Chicken Nuggets', 'FISH & CHICKEN BITES', 'Chicken Nuggets', 7],
        ['Fish Fingers', 'FISH & CHICKEN BITES', 'Fish Fingers', 6],
        ['Half Possin Chicken & Chips', 'POSSIN CHICKEN', 'Chicken', 1],
        ['Full Possin Chicken & Chips', 'POSSIN CHICKEN', 'Chicken', 2],
        ['½ Fried Chicken Breast', 'FRIED CHICKEN', 'Chicken Breast', 0.5],
        ['½ Fried Chicken Leg', 'FRIED CHICKEN', 'Drumsticks', 1],
        ['Half Fried Chicken', 'FRIED CHICKEN', 'Chicken', 1],
        ['Full Fried Chicken', 'FRIED CHICKEN', 'Chicken', 2],
        ['Possin Wings', 'WINGS', 'Wings', 6],
        ['Fried Wings', 'WINGS', 'Wings', 6],
        ['Masala Wings', 'WINGS', 'Wings', 6],
        ['Mabuyu Lollies', 'ICE LOLLIES', 'Ice Lolly', 1],
        ['Choc Sticks', 'ICE LOLLIES', 'Ice Lolly', 1],
        ['Milk Banana Lollies', 'ICE LOLLIES', 'Ice Lolly', 1],
        ['Keema Chapati', 'SNACKS', 'Chapati', 1],
        ['Chicken Chapati', 'SNACKS', 'Chapati', 1],
        ['Chapati', 'SNACKS', 'Chapati', 1],
        ['Sausage', 'SNACKS', 'Sausage', 1],
        ['Mandazi', 'SNACKS', 'Mandazi', 1],
        ['Mutton Samosa', 'SNACKS', 'Mutton Samosa', 4],
        ['Veg Samosa (Per Plate)', 'VEGETERIAN', 'Veg Samosa', 3],
        ['Daal Bhajia (Per Plate)', 'VEGETERIAN', 'Daal Bhajia', 6],
        ['Fried Drumsticks (3)', 'DRUMSTICKS', 'Drumsticks', 3],
        ['Possin Drumsticks (3)', 'DRUMSTICKS', 'Drumsticks', 3],
        ['Masala Drumsticks (3)', 'DRUMSTICKS', 'Drumsticks', 3],
        ['Coke (Can)', 'SOFT DRINKS (CAN)', 'Coke (Can)', 1],
        ['Coca-Cola (Bottle)', 'SOFT DRINKS (BOTTLE)', 'Coca-Cola (Bottle)', 1],
    ];

    $cart = [];
    foreach ($recipes as [$name, $category, $inventoryName, $deductPerItem]) {
        $menuItem = Item::create([
            'name' => $name,
            'category' => $category,
            'price' => 100,
            'stock' => 10,
        ]);
        $cart[] = ['id' => $menuItem->id, 'quantity' => 1];
        Inventory::firstOrCreate(
            ['item_name' => $inventoryName],
            ['quantity' => 100],
        );
    }

    $this->actingAs($user)->post(route('orders.store'), [
        'order_type' => 'Dine-in',
        'order_taker' => 'Amina',
        'customer_name' => 'Customer',
        'payment_status' => 'paid',
        'payment_method' => 'cash',
        'cart' => $cart,
    ])->assertSessionHasNoErrors();

    expect(Order::query()->latest('id')->value('payment_method'))->toBe('cash');

    foreach ([
        'Chicken Nuggets' => 93,
        'Fish Fingers' => 94,
        'Chicken' => 94,
        'Chicken Breast' => 99.5,
        'Wings' => 82,
        'Ice Lolly' => 97,
        'Chapati' => 97,
        'Sausage' => 99,
        'Mandazi' => 99,
        'Mutton Samosa' => 96,
        'Veg Samosa' => 97,
        'Daal Bhajia' => 94,
        'Drumsticks' => 90,
        'Coke (Can)' => 99,
        'Coca-Cola (Bottle)' => 99,
    ] as $inventoryName => $expectedQuantity) {
        expect((float) Inventory::where('item_name', $inventoryName)->value('quantity'))
            ->toBe((float) $expectedQuantity);
    }

    $this->assertDatabaseMissing('inventory', ['item_name' => 'Possin Chicken Portions']);
    $this->assertDatabaseMissing('inventory', ['item_name' => 'Fried Chicken Portions']);
});
