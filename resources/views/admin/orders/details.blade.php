{{--
    Detalji porudžbine (modal na "Sve porudžbine"). Učitava se preko GET /admin/orders/{id}/details.
    Iste oznake stavki kao kartica na "Porudžbine uživo" (kds-item), cene samo iz sačuvanih vrednosti.
--}}
@php
    $statusMap = [
        'primljena' => ['Na čekanju', 'is-waiting'],
        'u_pripremi' => ['U pripremi', 'is-preparing'],
        'dostavlja_se' => ['U dostavi', 'is-delivering'],
        'zavrsena' => ['Završena', 'is-done'],
        'rejected' => ['Odbijena', 'is-rejected'],
        'otkazana' => ['Otkazana', 'is-cancelled'],
    ];
    [$statusLabel, $statusClass] = $statusMap[mb_strtolower((string) $order->status)] ?? [ucfirst((string) $order->status), 'is-other'];

    $info = is_array($order->delivery_info) ? $order->delivery_info : (json_decode((string) $order->delivery_info, true) ?? []);
    $isDelivery = $order->order_type === 'delivery';
    $rsd = fn ($value) => number_format((float) $value, 0, ',', '.').' RSD';
    $cutleryLabels = ['stapici' => '🥢 Štapići', 'plasticni' => '🍴 Plastični pribor', 'bez' => 'Bez pribora'];

    $deliveryPrice = (float) ($order->delivery_price ?? 0);
    $productsTotal = (float) $order->total_price - $deliveryPrice;
@endphp

<div class="mwa-od">

    {{-- ===== Zaglavlje ===== --}}
    <div class="mwa-od__head">
        <div>
            <div class="mwa-od__id">Porudžbina #{{ $order->id }}</div>
            <div class="mwa-od__date">
                <i class="bi bi-calendar3"></i> {{ $order->created_at?->format('d.m.Y. \u H:i') }}
                @if($order->ready_at)
                    · <i class="bi bi-stopwatch"></i> spremno u {{ \Carbon\Carbon::parse($order->ready_at)->format('H:i') }}
                @endif
            </div>
        </div>
        <div class="mwa-od__badges">
            <span class="kds-type {{ $isDelivery ? 'is-delivery' : 'is-takeaway' }}">
                <i class="bi {{ $isDelivery ? 'bi-scooter' : 'bi-bag' }}"></i> {{ $isDelivery ? 'Dostava' : 'Preuzimanje' }}
            </span>
            <span class="mwa-od__status {{ $statusClass }}">{{ $statusLabel }}</span>
        </div>
    </div>

    {{-- ===== Kupac ===== --}}
    <div class="mwa-od__section">
        <h6 class="mwa-od__title"><i class="bi bi-person"></i> Kupac</h6>
        <dl class="mwa-od__grid">
            <dt>Ime</dt>
            <dd>{{ $info['ime'] ?? '—' }}</dd>

            @if(!empty($info['telefon']))
                <dt>Telefon</dt>
                <dd><a href="tel:{{ preg_replace('/[^0-9+]/', '', $info['telefon']) }}">{{ $info['telefon'] }}</a></dd>
            @endif

            @if($isDelivery)
                <dt>Adresa</dt>
                <dd>{{ $info['adresa'] ?? '—' }}</dd>

                @if($order->delivery_zone)
                    <dt>Zona</dt>
                    <dd>{{ $order->delivery_zone }} <span class="text-muted">· dostava {{ $rsd($deliveryPrice) }}</span></dd>
                @endif
            @endif
        </dl>
    </div>

    @if(!empty($info['napomena']))
        <div class="kds-note mx-0">
            <i class="bi bi-chat-left-text"></i>
            <div><strong>Napomena kupca:</strong> {{ $info['napomena'] }}</div>
        </div>
    @endif

    @if($order->status === 'rejected')
        <div class="kds-alert is-danger mx-0">
            <i class="bi bi-x-octagon"></i>
            <div><strong>Razlog odbijanja:</strong> {{ $order->rejection_reason ?? '—' }}</div>
        </div>
    @endif

    {{-- ===== Stavke ===== --}}
    <div class="mwa-od__section">
        <h6 class="mwa-od__title"><i class="bi bi-basket"></i> Proizvodi</h6>
        <ul class="kds-items mwa-od__items">
            @foreach($order->orderProducts as $item)
                @php
                    $d = is_array($item->details) ? $item->details : (json_decode((string) $item->details, true) ?? []);
                    $breakdown = is_array($item->price_breakdown) ? $item->price_breakdown : [];
                    $original = (float) ($breakdown['base_price'] ?? 0);
                    $discounted = (float) ($breakdown['discounted_price'] ?? $item->unit_price ?? 0);
                    $hasDiscount = (int) ($breakdown['discount_percent'] ?? 0) > 0 && $original > $discounted;
                    $addonsPrice = (float) ($breakdown['addons_total'] ?? 0);
                    $sizeExtra = (float) ($breakdown['size_surcharge'] ?? 0);
                    $addonNames = $item->addOnNames();

                    $options = array_values(array_filter([
                        ! empty($d['size']) ? ['Veličina', ucfirst($d['size']).($sizeExtra > 0 ? ' (+'.number_format($sizeExtra, 0, ',', '.').')' : '')] : null,
                        ! empty($d['sos']) ? ['Sos', $d['sos']] : null,
                        ! empty($d['meat']) ? ['Meso', $d['meat']] : null,
                        ! empty($addonNames) ? ['Dodaci', implode(', ', $addonNames).($addonsPrice > 0 ? ' (+'.number_format($addonsPrice, 0, ',', '.').')' : '')] : null,
                        ($d['mix_rice'] ?? null) === 'da' ? ['Pirinač', 'meša se'] : null,
                        ($d['mix_rice'] ?? null) === 'ne' ? ['Pirinač', 'ne meša se'] : null,
                        ! empty($d['cutlery']) ? ['Pribor', $cutleryLabels[$d['cutlery']] ?? '—'] : null,
                    ]));
                @endphp

                <li class="kds-item">
                    <span class="kds-item__qty">{{ $item->quantity }}×</span>

                    <div class="kds-item__body">
                        <div class="kds-item__name">{{ $item->product->name ?? 'Proizvod više nije u ponudi' }}</div>

                        @if(!empty($d['spice']))
                            <span class="kds-spice">🌶️ <strong>Ljutina:</strong> {{ $d['spice'] }}</span>
                        @endif

                        @if($options)
                            <div class="kds-item__options">
                                @foreach($options as [$optionLabel, $optionValue])
                                    <span class="kds-opt"><span class="kds-opt__label">{{ $optionLabel }}:</span> {{ $optionValue }}</span>
                                @endforeach
                            </div>
                        @endif

                        @if(!empty($d['notes']))
                            <div class="kds-chef-note">🧑‍🍳 <strong>Poruka kuvaru:</strong> {{ $d['notes'] }}</div>
                        @endif
                    </div>

                    <div class="kds-item__price">
                        @if(! $item->hasStoredPrice())
                            <span class="text-muted fst-italic small">cena nije dostupna</span>
                        @else
                            @if($hasDiscount)
                                <s class="kds-item__old">{{ number_format($original * $item->quantity, 0, ',', '.') }}</s>
                            @endif
                            <strong>{{ $rsd($item->line_total) }}</strong>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>

    {{-- ===== Obračun ===== --}}
    <div class="mwa-od__summary">
        @if($deliveryPrice > 0)
            <div><span>Proizvodi</span><span>{{ $rsd($productsTotal) }}</span></div>
            <div><span>Dostava</span><span>{{ $rsd($deliveryPrice) }}</span></div>
        @endif
        <div class="mwa-od__total"><span>Ukupno</span><strong>{{ $rsd($order->total_price) }}</strong></div>
    </div>
</div>
