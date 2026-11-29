@extends('layouts.site')

@section('content')
@php
    /** Cena u formatu "1.290 RSD" */
    $rsd = fn ($value) => number_format((float) $value, 0, ',', '.').' RSD';

    /*
     * Statusi iz baze → naziv i stil oznake (isti nazivi kao u admin istoriji).
     * Baza trenutno koristi: primljena, u_pripremi, dostavlja_se, zavrsena, rejected, Otkazana.
     * "prihvacena" i "spremna" su tu za buduće statuse – danas ih aplikacija ne upisuje.
     */
    $statusMap = [
        'primljena' => ['Na čekanju', 'is-waiting', 'bi-hourglass-split'],
        'prihvacena' => ['Prihvaćena', 'is-accepted', 'bi-check2-circle'],
        'u_pripremi' => ['U pripremi', 'is-preparing', 'bi-fire'],
        'spremna' => ['Spremna', 'is-ready', 'bi-bag-check'],
        'dostavlja_se' => ['Na dostavi', 'is-delivering', 'bi-scooter'],
        'zavrsena' => ['Završena', 'is-done', 'bi-check-circle-fill'],
        'rejected' => ['Odbijena', 'is-rejected', 'bi-x-circle'],
        'otkazana' => ['Otkazana', 'is-cancelled', 'bi-slash-circle'],
    ];

    $statusFor = fn ($status) => $statusMap[mb_strtolower((string) $status)] ?? [ucfirst((string) $status), 'is-waiting', 'bi-circle'];

    $cutleryLabels = ['stapici' => 'Štapići', 'plasticni' => 'Plastični pribor'];
@endphp


<div class="mw-orders-page">
<div class="container mw-orders">

    <div class="mw-orders__head">
        <h1 class="mw-orders__title">Moje narudžbine</h1>
        <a href="{{ route('index') }}" class="btn mw-btn-primary"><i class="bi bi-plus-lg me-1"></i> Nova porudžbina</a>
    </div>

    @include('user.partials.account-tabs')

    @if($orders->isEmpty())
        {{-- ================= PRAZNO STANJE ================= --}}
        <div class="mw-panel mw-orders__empty">
            <div class="mw-drawer__empty-icon"><i class="bi bi-receipt"></i></div>
            <h2>Još nemate narudžbina</h2>
            <p>Kada poručite, ovde ćete videti status i istoriju svojih porudžbina.</p>
            <a href="{{ route('index') }}" class="btn mw-btn-primary">Pogledaj jelovnik</a>
        </div>
    @else
        {{-- ================= STATISTIKA ================= --}}
        <div class="mw-orders__stats">
            <div class="mw-stat">
                <span class="mw-stat__icon"><i class="bi bi-receipt"></i></span>
                <div>
                    <div class="mw-stat__label">Ukupno porudžbina</div>
                    <div class="mw-stat__value">{{ $stats['total_orders'] }}</div>
                </div>
            </div>
            <div class="mw-stat">
                <span class="mw-stat__icon mw-stat__icon--gold"><i class="bi bi-wallet2"></i></span>
                <div>
                    <div class="mw-stat__label">Ukupno potrošeno</div>
                    <div class="mw-stat__value">{{ $rsd($stats['total_spent']) }}</div>
                    <div class="mw-stat__hint">samo prihvaćene porudžbine (bez čekanja, odbijenih i otkazanih)</div>
                </div>
            </div>
        </div>

        {{-- ================= AKTIVNE ================= --}}
        @if($activeOrders->isNotEmpty())
            <section class="mw-orders__section">
                <h2 class="mw-orders__section-title"><span class="mw-live-dot"></span> Trenutne porudžbine</h2>
                @foreach($activeOrders as $order)
                    @include('user.orders.partials.order-card', ['order' => $order, 'isActive' => true])
                @endforeach
            </section>
        @endif

        {{-- ================= ISTORIJA ================= --}}
        <section class="mw-orders__section">
            <h2 class="mw-orders__section-title">Istorija porudžbina</h2>
            @forelse($historyOrders as $order)
                @include('user.orders.partials.order-card', ['order' => $order, 'isActive' => false])
            @empty
                <p class="mw-orders__muted">Još uvek nemate prethodnih porudžbina.</p>
            @endforelse
        </section>
    @endif

</div>
</div>
@endsection
