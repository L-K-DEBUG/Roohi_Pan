@extends('layouts.business')

@section('title', 'Manage Prices - Roohi Pan')

@section('content')
<header class="page-header">
    <div><p class="eyebrow">Owner tools</p><h1>Manage Prices</h1></div>
</header>
<p class="page-intro">Update the selling price for any menu item. Price changes apply to new orders only.</p>

<section class="panel table-panel">
    <div class="table-scroll">
        <table>
            <thead><tr><th>Item</th><th>Category</th><th>Current Price (KSh)</th><th>New Price (KSh)</th><th></th></tr></thead>
            <tbody>
            @forelse ($items as $item)
                <tr id="item-{{ $item->id }}">
                    <td>{{ $item->name }}</td>
                    <td>{{ $item->category }}</td>
                    <td>KSh {{ number_format((float) $item->price, 2) }}</td>
                    <td colspan="2">
                        <form class="inline-form" method="POST" action="{{ route('prices.update', $item) }}">
                            @csrf
                            @method('PATCH')
                            <label>
                                <span class="sr-only">New price for {{ $item->name }}</span>
                                <input type="number" name="price" min="0.01" max="99999999.99" step="0.01" value="{{ old('price', number_format((float) $item->price, 2, '.', '')) }}" required>
                            </label>
                            <button class="button button-small button-primary" type="submit">Save Price</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No menu items found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
