{{--
    Kartica porudžbine za ekran "Porudžbine uživo" (POS/KDS stil).
    Klase i data-atributi koje koristi JavaScript u admin/orders/index.blade.php moraju ostati:
    .order-card + data-status, .open-accept-modal / .open-reject-modal / .mark-ready-btn + data-id,
    .countdown + data-ready-at, .late-badge unutar [data-countdown-box].
--}}
@php
    $statusMap = [
        'primljena' => ['is-waiting', 'Na čekanju', 'bi-hourglass-split'],
        'u_pripremi' => ['is-preparing', 'U pripremi', 'bi-fire'],
        'dostavlja_se' => ['is-delivering', 'U dostavi', 'bi-scooter'],
        'rejected' => ['is-rejected', 'Odbijeno', 'bi-x-circle'],
    ];

    [$statusClass, $statusLabel, $statusIcon] = $statusMap[$order->status] ?? ['is-other', ucfirst((string) $order->status), 'bi-circle'];

    $info = $order->delivery_info;
    if (is_string($info)) {
        $info = json_decode($info, true);
    }
    $info = $info ?? [];

    $isDelivery = $order->order_type === 'delivery';
    $createdAt = $order->created_at;
    $minutesAgo = $createdAt ? (int) $createdAt->diffInMinutes(now()) : null;
    $rsd = fn ($value) => number_format((float) $value, 0, ',', '.').' RSD';

    $cutleryLabels = ['stapici' => '🥢 Štapići', 'plasticni' => '🍴 Plastični pribor', 'bez' => 'Bez pribora'];
@endphp

<article class="kds-card order-card {{ $statusClass }}"
         data-order-id="{{ $order->id }}"
         data-status="{{ $order->status }}">

    {{-- ===== Zaglavlje: broj, vreme, tip, status ===== --}}
    <header class="kds-card__head">
        <div class="kds-card__title">
            <span class="kds-card__id">#{{ $order->id }}</span>
            <span class="kds-type {{ $isDelivery ? 'is-delivery' : 'is-takeaway' }}">
                <i class="bi {{ $isDelivery ? 'bi-scooter' : 'bi-bag' }}"></i>
                {{ $isDelivery ? 'Dostava' : 'Preuzimanje' }}
            </span>
        </div>
        <div class="kds-card__meta">
            @if($createdAt)
                <span class="kds-time" title="Primljena {{ $createdAt->format('d.m.Y. H:i') }}">
                    <i class="bi bi-clock"></i>
                    {{ $createdAt->isToday() ? $createdAt->format('H:i') : $createdAt->format('d.m. H:i') }}
                </span>
                @if($order->status === 'primljena' && $minutesAgo !== null)
                    <span class="kds-age {{ $minutesAgo >= 10 ? 'is-old' : '' }}">
                        {{ $minutesAgo < 1 ? 'upravo' : 'pre '.$minutesAgo.' min' }}
                    </span>
                @endif
            @endif
            <span class="kds-status {{ $statusClass }}"><i class="bi {{ $statusIcon }}"></i> {{ $statusLabel }}</span>
        </div>
    </header>

    {{-- ===== Kupac ===== --}}
    <div class="kds-customer">
        <div class="kds-customer__name"><i class="bi bi-person"></i> {{ $info['ime'] ?? '—' }}</div>

        @if(!empty($info['telefon']))
            <a class="kds-customer__phone" href="tel:{{ preg_replace('/[^0-9+]/', '', $info['telefon']) }}">
                <i class="bi bi-telephone"></i> {{ $info['telefon'] }}
            </a>
        @endif

        @if($isDelivery)
            <div class="kds-customer__address">
                <i class="bi bi-geo-alt"></i>
                <span>{{ $info['adresa'] ?? '—' }}</span>
                @if($order->delivery_zone)
                    <span class="kds-zone">{{ $order->delivery_zone }} · +{{ $rsd($order->delivery_price) }}</span>
                @endif
            </div>
        @endif
    </div>

    {{-- ===== Odbijena porudžbina ===== --}}
    @if($order->status === 'rejected')
        <div class="kds-alert is-danger">
            <i class="bi bi-x-octagon"></i>
            <div><strong>Porudžbina je odbijena</strong><br>Razlog: {{ $order->rejection_reason ?? '—' }}</div>
        </div>
    @endif

    {{-- ===== Odbrojavanje do završetka (u pripremi) ===== --}}
    @if($order->status === 'u_pripremi' && $order->ready_at)
        <div class="kds-countdown" data-countdown-box>
            <span class="kds-countdown__label"><i class="bi bi-stopwatch"></i> Spremno za</span>
            <span class="kds-countdown__time countdown"
                  data-ready-at="{{ \Carbon\Carbon::parse($order->ready_at)->toIso8601String() }}">--</span>
            <span class="kds-countdown__at">u {{ \Carbon\Carbon::parse($order->ready_at)->format('H:i') }}</span>
            <span class="kds-late late-badge d-none">KASNI</span>
        </div>
    @endif

    {{-- ===== Dostava na putu: automatski "Završena" kad istekne vreme dostave (server, orders:finish) ===== --}}
    @if($order->status === 'dostavlja_se' && $order->ready_at)
        <div class="kds-countdown is-delivery" data-countdown-box>
            <span class="kds-countdown__label"><i class="bi bi-scooter"></i> Dostava za</span>
            <span class="kds-countdown__time countdown"
                  data-ready-at="{{ \Carbon\Carbon::parse($order->ready_at)->toIso8601String() }}">--</span>
            <span class="kds-countdown__at">završava se u {{ \Carbon\Carbon::parse($order->ready_at)->format('H:i') }}</span>
            <span class="kds-late late-badge d-none">ZAVRŠAVA SE</span>
        </div>
    @endif

    {{-- ===== Napomena kupca ===== --}}
    @if(!empty($info['napomena']))
        <div class="kds-note">
            <i class="bi bi-chat-left-text"></i>
            <div><strong>Napomena kupca:</strong> {{ $info['napomena'] }}</div>
        </div>
    @endif

    {{-- ===== Stavke ===== --}}
    <ul class="kds-items">
        @foreach($order->orderProducts as $item)
            @php
                $d = $item->details;
                if (is_string($d)) {
                    $d = json_decode($d, true);
                }
                $d = $d ?? [];

                // Samo cena sačuvana u trenutku poručivanja – nikad se ne preračunava po današnjem cenovniku
                $hasStoredPrice = $item->hasStoredPrice();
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
                    <div class="kds-item__name">{{ $item->product->name ?? 'Proizvod' }}</div>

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
                    @if(! $hasStoredPrice)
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

    {{-- ===== Ukupno i akcije ===== --}}
    <footer class="kds-card__foot">
        <div class="kds-total">
            <span>Ukupno</span>
            <strong>{{ $rsd($order->total_price) }}</strong>
        </div>

        <div class="kds-actions">
            @if($order->status === 'primljena')
                <button type="button" class="kds-btn is-reject open-reject-modal" data-id="{{ $order->id }}">
                    <i class="bi bi-x-lg"></i> Odbij
                </button>
                <button type="button" class="kds-btn is-accept open-accept-modal" data-id="{{ $order->id }}">
                    <i class="bi bi-check-lg"></i> Prihvati
                </button>
            @elseif($order->status === 'u_pripremi' && $isDelivery)
                {{-- Dostava: bira se vreme dostave, pa porudžbina prelazi u "U dostavi" --}}
                <button type="button" class="kds-btn is-ready open-delivery-modal" data-id="{{ $order->id }}">
                    <i class="bi bi-scooter"></i> Spremno za dostavu
                </button>
            @elseif($order->status === 'u_pripremi')
                {{-- Preuzimanje: odmah "Završena" (kao i do sada) --}}
                <button type="button" class="kds-btn is-ready mark-ready-btn" data-id="{{ $order->id }}">
                    <i class="bi bi-bag-check"></i> Spremno za preuzimanje
                </button>
            @endif
        </div>
    </footer>
</article>
