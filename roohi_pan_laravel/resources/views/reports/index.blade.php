@extends('layouts.business')

@section('title', 'Reports - Roohi Pan')

@section('content')
<header class="page-header">
    <div><p class="eyebrow">Sales overview</p><h1>Reports</h1></div>
    <button class="button button-primary no-print" type="button" onclick="window.print()">Print Report</button>
</header>
<nav class="filter-tabs no-print" aria-label="Report period">
    @foreach (['today' => 'Today', 'week' => 'This Week', 'month' => 'This Month', 'year' => 'This Year'] as $key => $label)
        <a class="{{ $filter === $key ? 'selected' : '' }}" href="{{ route('reports.index', ['filter' => $key]) }}">{{ $label }}</a>
    @endforeach
</nav>
<section class="stats-grid">
    <article class="stat-card stat-dark"><h2>Revenue (paid)</h2><p>KSh {{ number_format($stats->revenue ?? 0) }}</p></article>
    <article class="stat-card stat-credit"><h2>Outstanding credit</h2><p>KSh {{ number_format($stats->credit ?? 0) }}</p></article>
    <article class="stat-card"><h2>Completed orders</h2><p>{{ $stats->orders ?? 0 }}</p></article>
    <article class="stat-card"><h2>Dine-in</h2><p>{{ $stats->dine_in ?? 0 }}</p></article>
    <article class="stat-card"><h2>Delivery</h2><p>{{ $stats->delivery ?? 0 }}</p></article>
</section>
<section class="panel report-section">
    <h2>Order Outcomes</h2>
    <div class="bar-chart" role="list" aria-label="Completed and cancelled orders">
        @foreach (['completed' => 'Completed', 'cancelled' => 'Cancelled'] as $status => $label)
            @php($barWidth = $orderCounts[$status] / $outcomeScale * 100)
            <div class="bar-chart-row" role="listitem">
                <span class="bar-chart-label">{{ $label }}</span>
                <div class="bar-chart-track" aria-hidden="true">
                    <div class="bar-chart-bar bar-chart-{{ $status }}" style="width: {{ number_format($barWidth, 2, '.', '') }}%"></div>
                </div>
                <strong class="bar-chart-value">{{ $orderCounts[$status] }}</strong>
            </div>
        @endforeach
    </div>
    <p class="muted">{{ $orderCounts['cancelled'] }} cancelled compared with {{ $orderCounts['completed'] }} completed. Cancellation rate: {{ number_format($cancellationRate, 1) }}% of all orders.</p>
</section>
<section class="panel table-panel report-section">
    <h2>Most Used Items (Top 5)</h2>
    <p class="muted">Quantity sold per item for completed orders in this period.</p>
    @if ($mostUsed->isNotEmpty())
        @php($maxUsedQuantity = (float) $mostUsed->max('total_qty'))
        <div class="bar-chart" role="list" aria-label="Top five items by quantity sold">
            @foreach ($mostUsed as $item)
                @php($barWidth = $maxUsedQuantity > 0 ? (float) $item->total_qty / $maxUsedQuantity * 100 : 0)
                <div class="bar-chart-row" role="listitem">
                    <span class="bar-chart-label">{{ $item->name }}</span>
                    <div class="bar-chart-track" aria-hidden="true">
                        <div class="bar-chart-bar bar-chart-items" style="width: {{ number_format($barWidth, 2, '.', '') }}%"></div>
                    </div>
                    <strong class="bar-chart-value">{{ $item->total_qty }}</strong>
                </div>
            @endforeach
        </div>
    @endif
    <div class="table-scroll"><table>
        <thead><tr><th>Item name</th><th>Quantity sold</th></tr></thead>
        <tbody>
        @forelse ($mostUsed as $item)
            <tr><td>{{ $item->name }}</td><td><strong>{{ $item->total_qty }}</strong></td></tr>
        @empty
            <tr><td colspan="2" class="empty-state">No items sold in this period.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
<section class="panel table-panel report-section">
    <h2>Detailed Order History</h2>
    <p class="muted">Completed orders with the team member and menu items recorded.</p>
    <div class="table-scroll"><table>
        <thead><tr><th>Order</th><th>Date &amp; time</th><th>Customer</th><th>Order taken by</th><th>Type</th><th>Payment method</th><th>Items sold</th><th>Total</th></tr></thead>
        <tbody>
        @forelse ($history as $order)
            <tr>
                <td><a href="{{ route('orders.receipt', $order) }}">#{{ $order->id }}</a></td>
                <td>{{ $order->created_at->format('d/m/Y H:i') }}</td>
                <td>{{ $order->customer_name ?: 'Walk-in Customer' }}</td>
                <td>{{ $order->order_taker ?: ($order->user ? ($order->user->username ?: $order->user->name) : 'Removed user') }}</td>
                <td>{{ $order->order_type }}</td>
                <td>{{ $order->payment_status === 'unpaid' ? 'Unpaid' : ($order->payment_method === 'mpesa' ? 'M-Pesa' : ($order->payment_method === 'cash' ? 'Cash' : 'Not recorded')) }}</td>
                <td>{{ $order->items->map(fn ($line) => $line->item->name . ' (' . $line->quantity . ')')->implode(', ') }}</td>
                <td><strong>KSh {{ number_format($order->total_amount) }}</strong></td>
            </tr>
        @empty
            <tr><td colspan="8" class="empty-state">No orders found for this period.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
@endsection
