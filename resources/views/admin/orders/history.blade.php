@extends('admin.layouts.admin')

@section('title', 'Sve porudžbine')
@section('header-title', 'Sve porudžbine')

@php
    $rsd = fn ($value) => number_format((float) $value, 0, ',', '.').' RSD';

    $badgeClasses = [
        'primljena' => 'is-waiting',
        'u_pripremi' => 'is-preparing',
        'dostavlja_se' => 'is-delivering',
        'zavrsena' => 'is-done',
        'rejected' => 'is-rejected',
        'otkazana' => 'is-cancelled',
    ];

    $periods = ['today' => 'Danas', 'yesterday' => 'Juče', '7days' => '7 dana', '30days' => '30 dana'];
    $hasFilters = collect($filters)->filter(fn ($value) => $value !== null && $value !== '')->isNotEmpty();
@endphp

@section('content')

{{-- ================= FILTERI ================= --}}
<form method="GET" action="{{ route('admin.orders.history') }}" class="mwa-panel mwa-filters" role="search">
    <div class="mwa-filters__search">
        <i class="bi bi-search"></i>
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control"
               placeholder="Broj porudžbine, ime kupca ili telefon" maxlength="100" aria-label="Pretraga porudžbina">
    </div>

    <div class="mwa-filters__row">
        <select name="status" class="form-select" aria-label="Status">
            <option value="">Svi statusi</option>
            @foreach($statusFilters as $value => $statusFilter)
                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $statusFilter['label'] }}</option>
            @endforeach
        </select>

        <select name="type" class="form-select" aria-label="Dostava ili preuzimanje">
            <option value="">Dostava i preuzimanje</option>
            <option value="delivery" @selected(($filters['type'] ?? '') === 'delivery')>Dostava</option>
            <option value="takeaway" @selected(($filters['type'] ?? '') === 'takeaway')>Preuzimanje</option>
        </select>

        @if($isEditor)
            <select name="restaurant" class="form-select" aria-label="Lokal">
                <option value="">Svi lokali</option>
                @foreach($restaurants as $restaurant)
                    <option value="{{ $restaurant->id }}" @selected((int) ($filters['restaurant'] ?? 0) === $restaurant->id)>{{ $restaurant->name }}</option>
                @endforeach
            </select>
        @endif

        <select name="period" class="form-select" aria-label="Period">
            <option value="">Ceo period</option>
            @foreach($periods as $value => $label)
                <option value="{{ $value }}" @selected(($filters['period'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>

        <div class="mwa-filters__dates">
            <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control" aria-label="Od datuma">
            <span>–</span>
            <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control" aria-label="Do datuma">
        </div>

        <div class="mwa-filters__actions">
            <button type="submit" class="btn btn-primary"><i class="bi bi-funnel"></i> Primeni</button>
            @if($hasFilters)
                <a href="{{ route('admin.orders.history') }}" class="btn btn-outline-secondary">Poništi</a>
            @endif
        </div>
    </div>
</form>

{{-- ================= REZIME ================= --}}
<div class="mwa-grid mwa-grid--summary">
    <div class="mwa-panel mwa-stat">
        <span class="mwa-stat__icon"><i class="bi bi-receipt"></i></span>
        <div>
            <div class="mwa-stat__label">{{ $hasFilters ? 'Pronađeno porudžbina' : 'Ukupno porudžbina' }}</div>
            <div class="mwa-stat__value">{{ $resultCount }}</div>
        </div>
    </div>
    <div class="mwa-panel mwa-stat">
        <span class="mwa-stat__icon mwa-stat__icon--green"><i class="bi bi-cash-stack"></i></span>
        <div>
            <div class="mwa-stat__label">Promet {{ $hasFilters ? '(izabrani filteri)' : '' }}</div>
            <div class="mwa-stat__value">{{ $rsd($totalRevenue) }}</div>
            <div class="mwa-stat__hint">prihvaćene porudžbine (bez čekanja, odbijenih i otkazanih)</div>
        </div>
    </div>
</div>

{{-- ================= LISTA ================= --}}
<section class="mwa-panel">
    @if($orders->isEmpty())
        <p class="mwa-empty">
            <i class="bi bi-inbox"></i>
            {{ $hasFilters ? 'Nema porudžbina za izabrane filtere.' : 'Još nema porudžbina.' }}
        </p>
    @else
        <div class="table-responsive">
            <table class="mwa-table mwa-orders-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Kupac</th>
                        @if($isEditor)<th>Lokal</th>@endif
                        <th>Tip</th>
                        <th>Vreme</th>
                        <th>Status</th>
                        <th class="text-end">Iznos</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($orders as $order)
                        @php
                            $statusKey = mb_strtolower($order->status);
                            $statusLabel = $statusFilters[$statusKey]['label'] ?? $order->status;
                            $info = is_array($order->delivery_info) ? $order->delivery_info : [];
                        @endphp
                        <tr>
                            <td class="fw-bold">#{{ $order->id }}</td>
                            <td>
                                <div class="fw-semibold">{{ $info['ime'] ?? '—' }}</div>
                                @if(! empty($info['telefon']))
                                    <small class="text-muted">{{ $info['telefon'] }}</small>
                                @endif
                            </td>
                            @if($isEditor)
                                <td>{{ $order->restaurant->name ?? '—' }}</td>
                            @endif
                            <td>
                                <i class="bi {{ $order->order_type === 'delivery' ? 'bi-scooter' : 'bi-bag' }}"></i>
                                {{ $order->order_type === 'delivery' ? 'Dostava' : 'Preuzimanje' }}
                            </td>
                            <td class="text-nowrap">{{ $order->created_at->format('d.m.Y. H:i') }}</td>
                            <td>
                                <span class="mwa-badge {{ $badgeClasses[$statusKey] ?? 'is-waiting' }}">{{ $statusLabel }}</span>
                                @if($statusKey === 'rejected' && $order->rejection_reason)
                                    <small class="d-block text-muted mt-1">Razlog: {{ $order->rejection_reason }}</small>
                                @endif
                                @if($statusKey === 'u_pripremi' && $order->ready_at)
                                    <small class="d-block text-muted mt-1"><i class="bi bi-clock"></i> Spremno oko {{ \Carbon\Carbon::parse($order->ready_at)->format('H:i') }}</small>
                                @endif
                            </td>
                            <td class="text-end fw-bold text-nowrap">{{ $rsd($order->total_price) }}</td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-order-details="{{ $order->id }}">
                                    Detalji
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-3">
            {{ $orders->links('pagination::bootstrap-5') }}
        </div>
    @endif
</section>

{{-- ================= DETALJI (postojeći modal) ================= --}}
<div class="modal fade" id="orderModal" tabindex="-1" aria-labelledby="orderModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" style="border:0; border-radius:14px;">
            <div class="modal-header">
                <h5 class="modal-title" id="orderModalTitle"><i class="bi bi-receipt"></i> Detalji porudžbine</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body" id="orderDetails"></div>
        </div>
    </div>
</div>

@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('orderModal');
    const body = document.getElementById('orderDetails');
    const modal = new bootstrap.Modal(modalEl);
    const loading = '<div class="text-center py-4"><div class="spinner-border text-danger" role="status"></div><p class="mt-2 mb-0">Učitavanje…</p></div>';

    document.querySelectorAll('[data-order-details]').forEach(button => {
        button.addEventListener('click', function () {
            body.innerHTML = loading;
            modal.show();

            // Server vraća već escape-ovan HTML i proverava da porudžbina pripada lokalu admina
            fetch(`/admin/orders/${this.dataset.orderDetails}/details`, { headers: { 'Accept': 'text/html' } })
                .then(res => {
                    if (!res.ok) throw new Error();
                    return res.text();
                })
                .then(html => { body.innerHTML = html; })
                .catch(() => { body.innerHTML = '<div class="mwa-alert mwa-alert--error">Detalji trenutno nisu dostupni.</div>'; });
        });
    });
});
</script>
@endsection
