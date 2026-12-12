@extends('layouts.business')

@section('title', 'Inventory - Roohi Pan')

@section('content')
<header class="page-header">
    <div><p class="eyebrow">Owner tools</p><h1>Inventory Tracker</h1></div>
    <button class="button button-primary no-print" type="button" onclick="window.print()">Print Inventory</button>
</header>

<p class="page-intro">Track ingredients, drinks, and other stock. Choose which new items to sell on the order screen. Items with 1 or less in stock will be flagged for restocking.</p>

<section class="panel no-print">
    <h2>Add Inventory Item</h2>
    <form method="POST" action="{{ route('inventory.store') }}" class="inline-form">
        @csrf
        <label>
            Item name
            <input type="text" name="item_name" value="{{ old('item_name') }}" maxlength="255" required>
        </label>
        <label>
            Starting quantity
            <input type="number" name="quantity" min="0" max="99999999.99" step="any" value="{{ old('quantity', '0') }}" required>
        </label>
        <label class="inventory-sale-option">
            <input type="checkbox" name="is_for_sale" value="1" @checked(old('is_for_sale'))>
            Show on the order screen
        </label>
        <label>
            Sale price (KSh; required if listed)
            <input type="number" name="price" min="0.01" max="99999999.99" step="0.01" value="{{ old('price') }}">
        </label>
        <button class="button button-primary" type="submit">Add Item</button>
    </form>
</section>

@foreach ($groups as $group => $items)
    @if (count($items))
        <section class="inventory-section">
            <h2 class="category-title">{{ $group }}</h2>
            <div class="inventory-grid">
        @foreach ($items as $item)
            <article id="inventory-item-{{ $item->id }}" class="inventory-card">
                <h2>{{ $item->item_name }}</h2>
                <p class="inventory-quantity">{{ rtrim(rtrim(number_format($item->quantity, 2, '.', ''), '0'), '.') }}</p>
                <p class="inventory-unit">
                    @if (in_array($group, ['Canned Soft Drinks', 'Bottled Soft Drinks'], true))
                        individual drinks
                    @elseif ($group === 'Chicken Breast')
                        chicken breasts (half order = 0.5)
                    @elseif ($item->item_name === 'Drumsticks')
                        drumsticks
                    @elseif ($item->item_name === 'Wings')
                        wings
                    @elseif ($item->item_name === 'Chicken Nuggets')
                        nuggets
                    @elseif ($item->item_name === 'Fish Fingers')
                        fish fingers
                    @elseif ($item->item_name === 'Chicken')
                        chicken portions
                    @else
                        pieces
                    @endif
                </p>
                <form method="POST" action="{{ route('inventory.adjust', $item) }}" class="inventory-adjust no-print">
                    @csrf
                    @method('PATCH')
                    @if ($item->item_name === 'Chicken Breast')
                        <input type="number" name="quantity" min="0.5" step="0.5" value="1" aria-label="Quantity to adjust for {{ $item->item_name }}">
                    @else
                        <input type="number" name="quantity" min="1" step="1" value="1" aria-label="Quantity to adjust for {{ $item->item_name }}">
                    @endif
                    <button class="button button-small button-soft" name="action" value="subtract" type="submit">−</button>
                    <button class="button button-small button-soft" name="action" value="add" type="submit">+</button>
                </form>
                <form method="POST" action="{{ route('inventory.destroy', $item) }}" class="no-print" onsubmit="return confirm('Remove this item from inventory and the order screen? Past orders will be kept.')">
                    @csrf
                    @method('DELETE')
                    <button class="button button-small button-danger" type="submit">Remove Item</button>
                </form>
            </article>
        @endforeach
            </div>
        </section>
    @endif
@endforeach
@endsection
