@extends('admin.layouts.admin')

@section('title', 'Dashboard')
@section('header-title', 'Dashboard')

@php
    $rsd = fn ($value) => number_format((float) $value, 0, ',', '.').' RSD';

    $statusBadges = [
        'primljena' => ['Na čekanju', 'is-waiting'],
        'u_pripremi' => ['U pripremi', 'is-preparing'],
        'dostavlja_se' => ['Na dostavi', 'is-delivering'],
        'zavrsena' => ['Završena', 'is-done'],
        'rejected' => ['Odbijena', 'is-rejected'],
        'otkazana' => ['Otkazana', 'is-cancelled'],
    ];
@endphp

@section('content')

@if(! $restaurant)
    <div class="mwa-panel">
        <p class="mwa-empty">Izaberite lokal u gornjem desnom uglu da biste videli njegovu statistiku.</p>
    </div>
@else

    {{-- ================= PORUDŽBINE NA ČEKANJU (najvažnije) ================= --}}
    <section class="mwa-panel mwa-pending {{ $pendingOrders->isEmpty() ? 'is-empty' : '' }}">
        <div class="mwa-panel__head">
            <h2 class="mwa-panel__title">
                <i class="bi bi-bell{{ $pendingOrders->isNotEmpty() ? '-fill text-warning' : '' }}"></i>
                Čekaju prihvatanje
                @if($summary['pending'] > 0)
                    <span class="mwa-badge is-waiting">{{ $summary['pending'] }}</span>
                @endif
            </h2>
            <a href="{{ route('admin.orders.index') }}" class="mwa-panel__link">Obradi porudžbine <i class="bi bi-arrow-right"></i></a>
        </div>

        @if($pendingOrders->isEmpty())
            <p class="mwa-empty"><i class="bi bi-check2-circle"></i> Nema porudžbina koje čekaju.</p>
        @else
            <ul class="mwa-pending__list">
                @foreach($pendingOrders as $order)
                    <li class="mwa-pending__item">
                        <span class="mwa-pending__id">#{{ $order->id }}</span>
                        <div class="mwa-pending__info">
                            <strong>{{ $order->delivery_info['ime'] ?? 'Kupac' }}</strong>
                            <small>
                                {{ $order->order_type === 'delivery' ? 'Dostava' : 'Preuzimanje' }} ·
                                {{ $order->orderProducts->map(fn ($item) => $item->quantity.'× '.($item->product->name ?? 'Proizvod'))->implode(', ') }}
                            </small>
                        </div>
                        <span class="mwa-pending__age" title="{{ $order->created_at->format('d.m.Y H:i') }}">
                            @php $waitingMinutes = (int) $order->created_at->diffInMinutes(now()); @endphp
                            <i class="bi bi-clock"></i> {{ $waitingMinutes < 60 ? $waitingMinutes.' min' : intdiv($waitingMinutes, 60).' h '.($waitingMinutes % 60).' min' }}
                        </span>
                        <span class="mwa-pending__total">{{ $rsd($order->total_price) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- ================= STATISTIKA ZA DANAS ================= --}}
    <div class="mwa-grid mwa-grid--stats">
        <div class="mwa-panel mwa-stat">
            <span class="mwa-stat__icon mwa-stat__icon--green"><i class="bi bi-cash-stack"></i></span>
            <div>
                <div class="mwa-stat__label">Današnji promet</div>
                <div class="mwa-stat__value">{{ $rsd($summary['today_revenue']) }}</div>
                <div class="mwa-stat__hint">prihvaćene porudžbine (bez čekanja, odbijenih i otkazanih)</div>
            </div>
        </div>
        <div class="mwa-panel mwa-stat">
            <span class="mwa-stat__icon"><i class="bi bi-receipt"></i></span>
            <div>
                <div class="mwa-stat__label">Porudžbine danas</div>
                <div class="mwa-stat__value">{{ $summary['today_orders'] }}</div>
                <div class="mwa-stat__hint">odbijeno danas: {{ $summary['rejected_today'] }}</div>
            </div>
        </div>
        <div class="mwa-panel mwa-stat">
            <span class="mwa-stat__icon mwa-stat__icon--gold"><i class="bi bi-fire"></i></span>
            <div>
                <div class="mwa-stat__label">U pripremi / na dostavi</div>
                <div class="mwa-stat__value">{{ $summary['preparing'] }} / {{ $summary['delivering'] }}</div>
                <div class="mwa-stat__hint">na čekanju: {{ $summary['pending'] }}</div>
            </div>
        </div>
        <div class="mwa-panel mwa-stat">
            <span class="mwa-stat__icon mwa-stat__icon--blue"><i class="bi bi-graph-up"></i></span>
            <div>
                <div class="mwa-stat__label">Prosečna porudžbina</div>
                <div class="mwa-stat__value">{{ $rsd($summary['average_order_value']) }}</div>
                <div class="mwa-stat__hint">današnje realizovane porudžbine</div>
            </div>
        </div>
    </div>

    <div class="mwa-grid mwa-grid--main">
        {{-- ================= GRAFIKON 14 DANA ================= --}}
        <section class="mwa-panel">
            <div class="mwa-panel__head">
                <h2 class="mwa-panel__title"><i class="bi bi-bar-chart"></i> Promet – poslednjih 14 dana</h2>
                <span class="text-muted small">Ukupno: <strong>{{ $rsd($revenue14Days) }}</strong></span>
            </div>
            <div class="mwa-chart" role="img" aria-label="Promet po danima za poslednjih 14 dana">
                @foreach($revenueByDay as $day)
                    <div class="mwa-chart__col" title="{{ $day['label'] }}: {{ $rsd($day['revenue']) }} ({{ $day['orders'] }} porudžbina)">
                        <div class="mwa-chart__bar {{ $day['revenue'] <= 0 ? 'is-empty' : '' }}"
                             style="height: {{ max(2, round($day['revenue'] / $revenueMax * 100)) }}%"></div>
                        <span class="mwa-chart__label">{{ $day['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- ================= STATUS LOKALA + NAJPRODAVANIJI ================= --}}
        <div class="mwa-grid">
            <section class="mwa-panel">
                <div class="mwa-toggle-card">
                    <div>
                        <h2 class="mwa-panel__title mb-1"><i class="bi bi-shop"></i> {{ $restaurant->name }}</h2>
                        <div class="small text-muted">
                            @if(! $restaurantOpen)
                                Ručno zatvoren – porudžbine se ne primaju.
                            @elseif($acceptingOrders)
                                Otvoren – prima porudžbine.
                            @else
                                Otvoren, ali je trenutno van radnog vremena.
                            @endif
                        </div>
                    </div>
                    <form method="POST" action="{{ route('admin.restaurant.toggle') }}">
                        @csrf
                        <button type="submit" class="mwa-btn {{ $restaurantOpen ? 'mwa-btn--danger' : 'mwa-btn--success' }}">
                            <i class="bi {{ $restaurantOpen ? 'bi-pause-circle' : 'bi-play-circle' }}"></i>
                            {{ $restaurantOpen ? 'Zatvori lokal' : 'Otvori lokal' }}
                        </button>
                    </form>
                </div>
            </section>

            <section class="mwa-panel">
                <div class="mwa-panel__head">
                    <h2 class="mwa-panel__title"><i class="bi bi-trophy"></i> Najprodavanije (30 dana)</h2>
                </div>
                @if($topProducts->isEmpty())
                    <p class="mwa-empty">Još nema podataka.</p>
                @else
                    <ol class="mwa-list">
                        @foreach($topProducts as $i => $product)
                            <li>
                                <span><span class="mwa-rank">{{ $i + 1 }}</span>{{ $product->name }}</span>
                                <strong class="text-nowrap">{{ $product->quantity }} kom</strong>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>
    </div>

    {{-- ================= POSLEDNJE PORUDŽBINE ================= --}}
    <section class="mwa-panel">
        <div class="mwa-panel__head">
            <h2 class="mwa-panel__title"><i class="bi bi-list-ul"></i> Poslednje porudžbine</h2>
            <a href="{{ route('admin.orders.history') }}" class="mwa-panel__link">Istorija <i class="bi bi-arrow-right"></i></a>
        </div>
        @if($recentOrders->isEmpty())
            <p class="mwa-empty">Još nema porudžbina.</p>
        @else
            <div class="table-responsive">
                <table class="mwa-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Kupac</th>
                            <th>Tip</th>
                            <th>Vreme</th>
                            <th>Status</th>
                            <th class="text-end">Iznos</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentOrders as $order)
                            @php [$label, $class] = $statusBadges[mb_strtolower($order->status)] ?? [$order->status, 'is-waiting']; @endphp
                            <tr>
                                <td class="fw-bold">#{{ $order->id }}</td>
                                <td>{{ $order->delivery_info['ime'] ?? '—' }}</td>
                                <td>{{ $order->order_type === 'delivery' ? 'Dostava' : 'Preuzimanje' }}</td>
                                <td class="text-nowrap">{{ $order->created_at->format('d.m. H:i') }}</td>
                                <td><span class="mwa-badge {{ $class }}">{{ $label }}</span></td>
                                <td class="text-end fw-bold text-nowrap">{{ $rsd($order->total_price) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endif

@endsection
