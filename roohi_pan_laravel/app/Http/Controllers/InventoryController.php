<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Item;
use App\Models\OrderItem;
use App\Support\InventoryRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(): View
    {
        $this->ensureOwner();

        $groups = [];
        foreach (InventoryRules::ingredientGroups() as $group => $names) {
            $groups[$group] = $this->inventoryItems($names);
        }

        $drinks = Item::query()
            ->whereIn('category', ['SOFT DRINKS (CAN)', 'SOFT DRINKS (BOTTLE)'])
            ->orderBy('name')
            ->get()
            ->groupBy('category');

        $groups['Canned Soft Drinks'] = $this->inventoryItems(
            $drinks->get('SOFT DRINKS (CAN)', collect())->pluck('name')->all(),
        );
        $groups['Bottled Soft Drinks'] = $this->inventoryItems(
            $drinks->get('SOFT DRINKS (BOTTLE)', collect())->pluck('name')->all(),
        );
        $groups['Other Inventory'] = Inventory::query()
            ->where('active', true)
            ->whereNotIn('item_name', $this->trackedNames())
            ->orderBy('item_name')
            ->get()
            ->all();

        return view('inventory.index', compact('groups'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureOwner();

        $isForSale = $request->boolean('is_for_sale');
        $data = $request->validate([
            'item_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('inventory', 'item_name')->where(fn ($query) => $query->where('active', true)),
            ],
            'quantity' => [
                'required',
                'numeric',
                'min:0',
                'max:99999999.99',
                ...($isForSale ? ['integer'] : ['decimal:0,2']),
            ],
            'is_for_sale' => ['nullable', 'boolean'],
            'price' => ['exclude_unless:is_for_sale,1', 'required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
        ]);

        $inventory = DB::transaction(function () use ($data, $isForSale): Inventory {
            $inventory = Inventory::query()
                ->where('item_name', $data['item_name'])
                ->first();

            $menuItem = $inventory?->menu_item_id
                ? Item::query()->findOrFail($inventory->menu_item_id)
                : null;

            if ($isForSale) {
                $menuItem ??= new Item();
                $menuItem->fill([
                    'name' => $data['item_name'],
                    'category' => 'OTHER',
                    'price' => $data['price'],
                    'stock' => (int) $data['quantity'],
                ]);
                $menuItem->save();
            } elseif ($menuItem) {
                $menuItem->update(['stock' => 0]);

                if (! OrderItem::query()->where('item_id', $menuItem->id)->exists()) {
                    $menuItem->delete();
                    $menuItem = null;
                }
            }

            $attributes = [
                'quantity' => $data['quantity'],
                'active' => true,
                'menu_item_id' => $isForSale ? $menuItem?->id : null,
            ];

            if ($inventory) {
                $inventory->update($attributes);

                return $inventory->fresh();
            }

            return Inventory::create([
                'item_name' => $data['item_name'],
                ...$attributes,
            ]);
        });

        return redirect()
            ->to(route('inventory.index').'#inventory-item-'.$inventory->id)
            ->with('status', 'Inventory item added.');
    }

    public function adjust(Request $request, Inventory $inventory): RedirectResponse
    {
        $this->ensureOwner();
        abort_unless($inventory->active, 404);
        $isTracked = in_array($inventory->item_name, $this->trackedNames(), true);

        $data = $request->validate([
            'action' => ['required', Rule::in(['add', 'subtract'])],
            'quantity' => [
                'required',
                'numeric',
                'gt:0',
                ...($inventory->item_name === 'Chicken Breast'
                    ? ['multiple_of:0.5']
                    : ($isTracked || $inventory->menu_item_id ? ['integer'] : ['decimal:0,2'])),
            ],
        ]);

        $updated = DB::transaction(function () use ($inventory, $data): bool {
            $lockedInventory = Inventory::query()->lockForUpdate()->findOrFail($inventory->id);

            if ($data['action'] === 'subtract' && $lockedInventory->quantity < $data['quantity']) {
                return false;
            }

            $method = $data['action'] === 'add' ? 'increment' : 'decrement';
            $lockedInventory->{$method}('quantity', $data['quantity']);

            if ($lockedInventory->menu_item_id) {
                $menuItem = Item::query()->lockForUpdate()->findOrFail($lockedInventory->menu_item_id);
                $menuItem->{$method}('stock', (int) $data['quantity']);
            }

            return true;
        });

        if (! $updated) {
            return redirect()
                ->to(route('inventory.index').'#inventory-item-'.$inventory->id)
                ->withErrors(['quantity' => 'Quantity cannot be reduced below zero.']);
        }

        return redirect()
            ->to(route('inventory.index').'#inventory-item-'.$inventory->id)
            ->with('status', 'Inventory quantity updated.');
    }

    public function destroy(Inventory $inventory): RedirectResponse
    {
        $this->ensureOwner();
        abort_unless($inventory->active, 404);

        DB::transaction(function () use ($inventory): void {
            $lockedInventory = Inventory::query()->lockForUpdate()->findOrFail($inventory->id);
            abort_unless($lockedInventory->active, 404);

            if ($lockedInventory->menu_item_id) {
                $menuItem = Item::query()->lockForUpdate()->findOrFail($lockedInventory->menu_item_id);
                $menuItem->update(['stock' => 0]);

                if (! OrderItem::query()->where('item_id', $menuItem->id)->exists()) {
                    $menuItem->delete();
                }
            }

            $lockedInventory->update([
                'quantity' => 0,
                'active' => false,
            ]);
        });

        return redirect()->route('inventory.index')->with('status', 'Inventory item removed.');
    }

    private function ensureOwner(): void
    {
        abort_unless(auth()->user()->isOwner(), 403);
    }

    private function inventoryItems(array $names): array
    {
        return collect($names)
            ->map(function (string $name): ?Inventory {
                $inventory = Inventory::query()->where('item_name', $name)->first();

                if ($inventory) {
                    return $inventory->active ? $inventory : null;
                }

                return Inventory::create(['item_name' => $name, 'quantity' => 0]);
            })
            ->filter()
            ->all();
    }

    private function trackedNames(): array
    {
        $ingredientNames = array_merge(...array_values(InventoryRules::ingredientGroups()));
        $drinkNames = Item::query()
            ->whereIn('category', ['SOFT DRINKS (CAN)', 'SOFT DRINKS (BOTTLE)'])
            ->pluck('name')
            ->all();

        return array_merge($ingredientNames, $drinkNames);
    }
}
