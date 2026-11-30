{{--
    Kartica jedne porudžbine na stranici "Moje narudžbine".
    Očekuje: $order, $isActive, $rsd, $statusFor, $cutleryLabels (iz user/orders/index.blade.php).
--}}
@php
    [$statusLabel, $statusClass, $statusIcon] = $statusFor($order->status);

    $info = is_array($order->delivery_info) ? $order->delivery_info : [];
    $isDelivery = $order->order_type === 'delivery';
    $isRejected = $order->status === 'rejected';

    // Procenjeno vreme postoji tek kada restoran prihvati porudžbinu (ready_at se upisuje pri prihvatanju)
    $readyAt = $order->ready_at && $order->status === 'u_pripremi'
        ? \Carbon\Carbon::parse($order->ready_at)
        : null;

    // Dostava na putu: ready_at je očekivano vreme dostave (restoran ga bira pri "Spremno za dostavu")
    $deliveryEta = $order->ready_at && $order->status === 'dostavlja_se'
        ? \Carbon\Carbon::parse($order->ready_at)
        : null;

    $hasItemPrices = $order->orderProducts->every(fn ($item) => $item->hasStoredPrice());
@endphp

<article class="mw-order {{ $isActive ? 'mw-order--active' : '' }} {{ $isRejected ? 'mw-order--rejected' : '' }}">

    <header class="mw-order__head">
        <div class="mw-order__id">
            <span class="mw-order__number">#{{ $order->id }}</span>
            <span class="mw-order__date">{{ $order->created_at->format('d.m.Y. \u H:i') }}</span>
        </div>
        <span class="mw-status {{ $statusClass }}"><i class="bi {{ $statusIcon }}"></i> {{ $statusLabel }}</span>
    </header>

    <div class="mw-order__meta">
        <span><i class="bi bi-geo-alt"></i> {{ $order->restaurant->name ?? 'Lokal' }}</span>
        <span><i class="bi {{ $isDelivery ? 'bi-scooter' : 'bi-bag' }}"></i> {{ $isDelivery ? 'Dostava' : 'Preuzimanje' }}</span>
        <span class="mw-order__total">{{ $rsd($order->total_price) }}</span>
    </div>

    @if($isActive)
        <div class="mw-order__progress">
            @if($order->status === 'primljena')
                <i class="bi bi-hourglass-split"></i> Čekamo da restoran prihvati porudžbinu.
            @elseif($readyAt)
                <i class="bi bi-clock"></i> Procenjeno vreme {{ $isDelivery ? 'polaska' : 'preuzimanja' }}: <strong>{{ $readyAt->format('H:i') }}</strong>
            @elseif($order->status === 'u_pripremi')
                <i class="bi bi-fire"></i> Porudžbina se priprema.
            @elseif($deliveryEta)
                <i class="bi bi-scooter"></i> Porudžbina je na putu do vas. Očekivana dostava oko <strong>{{ $deliveryEta->format('H:i') }}</strong>.
            @elseif($order->status === 'dostavlja_se')
                <i class="bi bi-scooter"></i> Porudžbina je na putu do vas.
            @endif
        </div>

        {{-- Push: obavesti me kad restoran prihvati ili odbije (samo dok porudžbina čeka ili se priprema) --}}
        @if(in_array($order->status, ['primljena', 'u_pripremi'], true))
            <button type="button" class="mw-push-btn" data-customer-push data-order-id="{{ $order->id }}">
                <i class="bi bi-bell"></i> <span data-push-label>Obaveštavaj me o porudžbini</span>
            </button>
        @endif
    @endif

    @if($isRejected)
        <div class="mw-order__rejection">
            <i class="bi bi-info-circle"></i>
            <div>
                <strong>Porudžbina je odbijena</strong>
                @if($order->rejection_reason)
                    <div>Razlog: {{ $order->rejection_reason }}</div>
                @endif
                @if($order->custom_rejection_reason)
                    <div>{{ $order->custom_rejection_reason }}</div>
                @endif
            </div>
        </div>
    @endif

    <details class="mw-order__details" @if($isActive) open @endif>
        <summary>
            <span>Detalji porudžbine</span>
            <small>{{ $order->orderProducts->sum('quantity') }} {{ $order->orderProducts->sum('quantity') === 1 ? 'stavka' : 'stavke' }}</small>
            <i class="bi bi-chevron-down"></i>
        </summary>

        <ul class="mw-order__items">
            @foreach($order->orderProducts as $item)
                @php
                    $details = is_array($item->details) ? $item->details : [];
                    $options = array_filter([
                        ! empty($details['size']) ? 'Veličina: '.ucfirst($details['size']) : null,
                        ! empty($details['sos']) ? 'Sos: '.$details['sos'] : null,
                        ! empty($details['meat']) ? 'Meso: '.$details['meat'] : null,
                        ! empty($details['spice']) ? 'Ljutina: '.$details['spice'] : null,
                        ($details['mix_rice'] ?? null) === 'da' ? 'Pirinač: meša se' : null,
                        ($details['mix_rice'] ?? null) === 'ne' ? 'Pirinač: ne meša se' : null,
                        $item->addOnNames() ? 'Dodaci: '.implode(', ', $item->addOnNames()) : null,
                        isset($cutleryLabels[$details['cutlery'] ?? '']) ? 'Pribor: '.$cutleryLabels[$details['cutlery']] : null,
                    ]);
                @endphp
                <li>
                    <div class="mw-order__item-main">
                        <span class="mw-co__qty">{{ $item->quantity }}×</span>
                        <span class="fw-semibold">{{ $item->product->name ?? 'Proizvod više nije u ponudi' }}</span>
                        @if($options)
                            <div class="mw-co__opts">{{ implode(' · ', $options) }}</div>
                        @endif
                        @if(! empty($details['notes']))
                            <div class="mw-co__opts fst-italic">„{{ $details['notes'] }}”</div>
                        @endif
                    </div>
                    @if($item->hasStoredPrice())
                        <span class="mw-order__item-price">{{ $rsd($item->line_total) }}</span>
                    @endif
                </li>
            @endforeach
        </ul>

        <dl class="mw-order__sums">
            @if($hasItemPrices)
                <div>
                    <dt>Proizvodi</dt>
                    <dd>{{ $rsd((float) $order->total_price - (float) $order->delivery_price) }}</dd>
                </div>
            @endif
            @if($isDelivery)
                <div>
                    <dt>Dostava{{ $order->delivery_zone ? ' ('.$order->delivery_zone.')' : '' }}</dt>
                    <dd>{{ (float) $order->delivery_price > 0 ? $rsd($order->delivery_price) : 'besplatna' }}</dd>
                </div>
            @endif
            <div class="mw-order__grand">
                <dt>Ukupno</dt>
                <dd>{{ $rsd($order->total_price) }}</dd>
            </div>
        </dl>

        @if(! $hasItemPrices)
            <p class="mw-orders__muted small mb-2">Za starije porudžbine prikazan je samo ukupan iznos.</p>
        @endif

        @if($isDelivery && ! empty($info['adresa']))
            <p class="mw-order__line"><i class="bi bi-house"></i> {{ $info['adresa'] }}</p>
        @endif
        @if(! empty($info['napomena']))
            <p class="mw-order__line"><i class="bi bi-chat-left-text"></i> {{ $info['napomena'] }}</p>
        @endif
    </details>

    @unless($isActive)
        <footer class="mw-order__foot">
            <form method="POST" action="{{ route('orders.repeat', $order->id) }}">
                @csrf
                <button type="submit" class="btn mw-btn-outline">
                    <i class="bi bi-arrow-repeat me-1"></i> Ponovi porudžbinu
                </button>
            </form>
        </footer>
    @endunless
</article>
