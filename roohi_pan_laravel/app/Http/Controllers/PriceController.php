<?php

namespace App\Http\Controllers;

use App\Models\Item;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PriceController extends Controller
{
    public function index(): View
    {
        $this->ensureOwner();
        $items = Item::query()->orderBy('category')->orderBy('name')->get();

        return view('prices.index', compact('items'));
    }

    public function update(Request $request, Item $item): RedirectResponse
    {
        $this->ensureOwner();

        $data = $request->validate([
            'price' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
        ]);

        $item->update(['price' => $data['price']]);

        return redirect()
            ->to(route('prices.index').'#item-'.$item->id)
            ->with('status', "{$item->name} price updated.");
    }

    private function ensureOwner(): void
    {
        abort_unless(auth()->user()->isOwner(), 403);
    }
}
