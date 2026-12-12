<?php

use App\Models\Item;
use App\Models\User;

test('owner can view menu prices and update an item price', function () {
    $owner = User::factory()->create(['role' => 'owner']);
    $item = Item::create([
        'name' => 'Chapati',
        'category' => 'SNACKS',
        'price' => 30,
        'stock' => 5,
    ]);

    $this->actingAs($owner)
        ->get(route('prices.index'))
        ->assertOk()
        ->assertSee('Manage Prices')
        ->assertSee('Chapati')
        ->assertSee('30.00');

    $this->patch(route('prices.update', $item), ['price' => '45.50'])
        ->assertRedirect(route('prices.index').'#item-'.$item->id)
        ->assertSessionHas('status', 'Chapati price updated.');

    $this->assertSame('45.50', $item->fresh()->price);
});

test('employees cannot view or update menu prices', function () {
    $employee = User::factory()->create(['role' => 'employee']);
    $item = Item::create([
        'name' => 'Chapati',
        'category' => 'SNACKS',
        'price' => 30,
        'stock' => 5,
    ]);

    $this->actingAs($employee)
        ->get(route('prices.index'))
        ->assertForbidden();

    $this->patch(route('prices.update', $item), ['price' => '45.50'])
        ->assertForbidden();

    $this->assertSame('30.00', $item->fresh()->price);
});

test('owner cannot set a zero or malformed menu price', function () {
    $owner = User::factory()->create(['role' => 'owner']);
    $item = Item::create([
        'name' => 'Chapati',
        'category' => 'SNACKS',
        'price' => 30,
        'stock' => 5,
    ]);

    $this->actingAs($owner)
        ->patch(route('prices.update', $item), ['price' => '0'])
        ->assertSessionHasErrors('price');

    $this->patch(route('prices.update', $item), ['price' => '12.345'])
        ->assertSessionHasErrors('price');

    $this->assertSame('30.00', $item->fresh()->price);
});
