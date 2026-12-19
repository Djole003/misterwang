@extends('admin.layouts.admin')

@section('title', 'Izveštaji')
@section('header-title', 'Izveštaji')

@php
    $rsd = fn ($value) => number_format((float) $value, 0, ',', '.').' RSD';
    $periodLabel = $from->isSameDay($to) ? $from->format('d.m.Y.') : $from->format('d.m.Y.').' – '.$to->format('d.m.Y.');
@endphp

@section('content')

{{-- ================= FILTERI ================= --}}
<form method="GET" action="{{ route('admin.reports') }}" class="mwa-panel mwa-filters" data-report-filters>
    <div class="mwa-filters__row">
        <select name="period" class="form-select" aria-label="Period" data-report-period>
            @foreach($periods as $value => $label)
                <option value="{{ $value }}" @selected(old('period', $period) === $value)>{{ $label }}</option>
            @endforeach
        </select>

        <div class="mwa-filters__dates" data-report-dates>
            <input type="date" name="from" value="{{ old('from', $period === 'custom' ? $from->toDateString() : '') }}"
                   class="form-control @error('from') is-invalid @enderror" aria-label="Od datuma">
            <span>–</span>
            <input type="date" name="to" value="{{ old('to', $period === 'custom' ? $to->toDateString() : '') }}"
                   class="form-control @error('to') is-invalid @enderror" aria-label="Do datuma">
        </div>

        @if($isEditor)
            <select name="scope" class="form-select" aria-label="Lokal">
                <option value="">{{ $restaurant?->name ?? 'Izabrani lokal' }} (iz header-a)</option>
                <option value="all" @selected($allRestaurants)>Svi lokali zajedno</option>
            </select>
        @endif

        <div class="mwa-filters__actions">
            <button type="submit" class="btn btn-primary"><i class="bi bi-funnel"></i> Prikaži</button>
        </div>
    </div>
</form>

@if(! $report)
    <div class="mwa-panel">
        <p class="mwa-empty">Izaberite lokal u gornjem desnom uglu da biste videli njegove izveštaje.</p>
    </div>
@else

    <p class="text-muted small mb-3">
        <i class="bi bi-calendar3"></i> {{ $periodLabel }}
        · <i class="bi bi-geo-alt"></i> {{ $allRestaurants ? 'Svi lokali' : $restaurant->name }}
        · Promet računa samo prihvaćene porudžbine (u pripremi, na dostavi, završene).
    </p>

    {{-- ================= KLJUČNI BROJEVI ================= --}}
    <div class="mwa-grid mwa-grid--stats">
        <div class="mwa-panel mwa-stat">
            <span class="mwa-stat__icon mwa-stat__icon--gold"><i class="bi bi-cash-stack"></i></span>
            <div>
                <div class="mwa-stat__label">Ukupan promet</div>
                <div class="mwa-stat__value" data-report="revenue">{{ $rsd($report['revenue']) }}</div>
                <div class="mwa-stat__hint">prihvaćene porudžbine</div>
            </div>
        </div>
        <div class="mwa-panel mwa-stat">
            <span class="mwa-stat__icon mwa-stat__icon--green"><i class="bi bi-check2-circle"></i></span>
            <div>
                <div class="mwa-stat__label">Prihvaćene porudžbine</div>
                <div class="mwa-stat__value">{{ $report['accepted_orders'] }}</div>
                <div class="mwa-stat__hint">od ukupno {{ $report['total_orders'] }}</div>
            </div>
        </div>
        <div class="mwa-panel mwa-stat">
            <span class="mwa-stat__icon mwa-stat__icon--blue"><i class="bi bi-receipt"></i></span>
            <div>
                <div class="mwa-stat__label">Prosečna porudžbina</div>
                <div class="mwa-stat__value">{{ $rsd($report['average_order_value']) }}</div>
                <div class="mwa-stat__hint">promet / prihvaćene</div>
            </div>
        </div>
        <div class="mwa-panel mwa-stat">
            <span class="mwa-stat__icon"><i class="bi bi-x-circle"></i></span>
            <div>
                <div class="mwa-stat__label">Odbijene / otkazane</div>
                <div class="mwa-stat__value">{{ $report['rejected_orders'] }} / {{ $report['cancelled_orders'] }}</div>
                <div class="mwa-stat__hint">odbijene · otkazane</div>
            </div>
        </div>
    </div>

    <div class="mwa-grid mwa-grid--main">
        {{-- ================= PROMET PO DANIMA ================= --}}
        <section class="mwa-panel">
            <div class="mwa-panel__head">
                <h2 class="mwa-panel__title"><i class="bi bi-bar-chart"></i> Promet po danima</h2>
                <span class="text-muted small">Ukupno: <strong>{{ $rsd($report['revenue']) }}</strong></span>
            </div>

            <div class="mwa-chart {{ $report['by_day']->count() > 31 ? 'mwa-chart--dense' : '' }}" role="img" aria-label="Promet po danima za izabrani period">
                @foreach($report['by_day'] as $day)
                    <div class="mwa-chart__col" title="{{ $day['label'] }}: {{ $rsd($day['revenue']) }} ({{ $day['orders'] }} porudžbina)">
                        <div class="mwa-chart__bar {{ $day['revenue'] <= 0 ? 'is-empty' : '' }}"
                             style="height: {{ max(2, round($day['revenue'] / $revenueMax * 100)) }}%"></div>
                        <span class="mwa-chart__label">{{ $day['label'] }}</span>
                    </div>
                @endforeach
            </div>

            <details class="mt-3">
                <summary class="small fw-semibold">Tabela po danima</summary>
                <div class="table-responsive mt-2 mwa-report-days">
                    <table class="mwa-table">
                        <thead>
                            <tr>
                                <th>Datum</th>
                                <th class="text-end">Prihvaćene</th>
                                <th class="text-end">Promet</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($report['by_day']->reverse() as $day)
                                <tr>
                                    <td>{{ \Carbon\Carbon::parse($day['date'])->format('d.m.Y.') }}</td>
                                    <td class="text-end">{{ $day['orders'] }}</td>
                                    <td class="text-end text-nowrap">{{ $rsd($day['revenue']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </section>

        {{-- ================= NAJPRODAVANIJI PROIZVODI ================= --}}
        <section class="mwa-panel">
            <div class="mwa-panel__head">
                <h2 class="mwa-panel__title"><i class="bi bi-trophy"></i> Najprodavaniji proizvodi</h2>
            </div>
            @if($report['top_products']->isEmpty())
                <p class="mwa-empty">Nema prodatih proizvoda u ovom periodu.</p>
            @else
                <ol class="mwa-list">
                    @foreach($report['top_products'] as $i => $product)
                        <li>
                            <span><span class="mwa-rank">{{ $i + 1 }}</span>{{ $product->name }}</span>
                            <span class="text-end text-nowrap">
                                <strong>{{ $product->quantity }} kom</strong>
                                <small class="d-block text-muted">{{ $rsd($product->revenue) }}</small>
                            </span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    </div>
@endif
@endsection

@section('scripts')
<script>
// Polja od–do su potrebna samo za proizvoljan period
document.querySelectorAll('[data-report-filters]').forEach(form => {
    const period = form.querySelector('[data-report-period]');
    const dates = form.querySelector('[data-report-dates]');
    const sync = () => {
        const custom = period.value === 'custom';
        dates.hidden = ! custom;
        dates.querySelectorAll('input').forEach(input => { input.disabled = ! custom; });
    };
    period.addEventListener('change', sync);
    sync();
});
</script>
@endsection
