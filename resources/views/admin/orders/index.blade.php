@extends('admin.layouts.admin')

@section('title', 'Narudžbine')
@section('header-title', 'Narudžbine')

@section('content')

<meta name="csrf-token" content="{{ csrf_token() }}">

{{-- Mobilni prikaz: prebacivanje između kolona (na tabletu i računaru obe kolone su vidljive) --}}
<div class="kds-tabs" role="tablist" aria-label="Porudžbine">
    <button type="button" class="kds-tabs__btn is-active" data-kds-tab="waiting" role="tab" aria-selected="true">
        <i class="bi bi-hourglass-split"></i> Na čekanju
        <span class="kds-tabs__count is-waiting" data-kds-tab-count="waiting">{{ $waitingOrders->count() }}</span>
    </button>
    <button type="button" class="kds-tabs__btn" data-kds-tab="preparing" role="tab" aria-selected="false">
        <i class="bi bi-fire"></i> U pripremi
        <span class="kds-tabs__count is-preparing" data-kds-tab-count="preparing">{{ $preparingOrders->count() }}</span>
    </button>
</div>

<div class="kds-board" data-kds-active="waiting">

    {{-- ================= NA ČEKANJU ================= --}}
    <section class="kds-col is-waiting" id="waiting-column" data-kds-col="waiting" aria-label="Porudžbine na čekanju">

        <header class="kds-col__head">
            <h2 class="kds-col__title"><span class="kds-dot is-waiting"></span> Na čekanju</h2>
            <span class="kds-col__count is-waiting waiting-count" data-kds-count="{{ $waitingOrders->count() }}">
                {{ $waitingOrders->count() }}
            </span>
        </header>

        <div class="kds-col__list">
            @forelse($waitingOrders as $order)
                @include('admin.orders.order-card', ['order' => $order])
            @empty
                <div class="kds-empty">
                    <i class="bi bi-inbox"></i>
                    <span>Nema novih narudžbina</span>
                </div>
            @endforelse
        </div>
    </section>

    {{-- ================= U PRIPREMI ================= --}}
    <section class="kds-col is-preparing" id="preparing-column" data-kds-col="preparing" aria-label="Porudžbine u pripremi">

        <header class="kds-col__head">
            <h2 class="kds-col__title"><span class="kds-dot is-preparing"></span> U pripremi</h2>
            <span class="kds-col__count is-preparing" data-kds-count="{{ $preparingOrders->count() }}">
                {{ $preparingOrders->count() }}
            </span>
        </header>

        <div class="kds-col__list">
            @forelse($preparingOrders as $order)
                @include('admin.orders.order-card', ['order' => $order])
            @empty
                <div class="kds-empty">
                    <i class="bi bi-cup-hot"></i>
                    <span>Nema porudžbina u pripremi</span>
                </div>
            @endforelse
        </div>

        {{-- Dostave na putu (prelaze u "Završena" automatski na serveru kad istekne vreme dostave) --}}
        @if($deliveringOrders->isNotEmpty())
            <header class="kds-col__head kds-col__head--sub">
                <h2 class="kds-col__title"><span class="kds-dot is-delivering"></span> U dostavi</h2>
                <span class="kds-col__count is-delivering">{{ $deliveringOrders->count() }}</span>
            </header>

            <div class="kds-col__list">
                @foreach($deliveringOrders as $order)
                    @include('admin.orders.order-card', ['order' => $order])
                @endforeach
            </div>
        @endif
    </section>

</div>

{{-- MODAL ZA PRIHVATANJE --}}
<div class="modal fade" id="acceptOrderModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Vreme pripreme</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body text-center">
                <p class="mb-3">Izaberi vreme pripreme (minuti)</p>

                <div class="d-flex flex-wrap justify-content-center gap-2">
                    @foreach([5,10,15,20,25,30,40,50,60,70] as $min)
                        <button
                            type="button"
                            class="btn btn-outline-primary prep-time-btn"
                            data-minutes="{{ $min }}">
                            {{ $min }} min
                        </button>
                    @endforeach
                </div>
            </div>

        </div>
    </div>
</div>

{{-- MODAL ZA VREME DOSTAVE ("Spremno za dostavu") --}}
<div class="modal fade" id="deliveryTimeModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Vreme dostave</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body text-center">
                <p class="mb-3">Za koliko minuta će porudžbina stići do kupca? Posle tog vremena automatski postaje „Završena".</p>

                <div class="d-flex flex-wrap justify-content-center gap-2">
                    @foreach(config('ordering.delivery_minutes_options', [10, 15, 20, 30, 40, 50, 60]) as $min)
                        <button
                            type="button"
                            class="btn btn-outline-primary delivery-time-btn"
                            data-minutes="{{ $min }}">
                            {{ $min }} min
                        </button>
                    @endforeach
                </div>
            </div>

        </div>
    </div>
</div>

{{-- MODAL ZA ODBIJANJE --}}
<div class="modal fade" id="rejectOrderModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">Odbij porudžbinu</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <input type="hidden" id="rejectOrderId">

                <label class="fw-bold mb-2">Razlog odbijanja:</label>

                <select id="rejectReason" class="form-select mb-3">
                    <option value="">Izaberi razlog...</option>
                    <option value="Restoran je prezauzet">Restoran je prezauzet</option>
                    <option value="Nedovoljno namirnica">Nedovoljno namirnica</option>
                    <option value="Tehnički problem">Tehnički problem</option>
                    <option value="Lokal trenutno ne prima porudžbine">Lokal trenutno ne prima porudžbine</option>
                    <option value="Neispravna porudžbina">Neispravna porudžbina</option>
                    <option value="Drugo">Drugo</option>
                </select>

                <textarea
                    id="rejectCustomReason"
                    class="form-control"
                    placeholder="Dodatno objašnjenje (opciono)"
                ></textarea>

            </div>

            <div class="modal-footer">
                <button class="btn btn-danger" id="confirmRejectBtn">
                    Potvrdi odbijanje
                </button>
            </div>

        </div>
    </div>
</div>

@endsection


@section('scripts')
<script>
let selectedOrderId = null;
let countdownIntervals = [];
const csrf = document.querySelector('meta[name="csrf-token"]').content;

const orderSound = new Audio("{{ asset('sounds/order.mp3') }}");
orderSound.loop = false;

let soundInterval = null;

/* UNLOCK AUDIO FOR TABLET / MOBILE */
document.addEventListener('DOMContentLoaded', () => {
    const unlockAudio = () => {
        orderSound.play().then(() => {
            orderSound.pause();
            orderSound.currentTime = 0;
        }).catch(() => {});

        document.removeEventListener('click', unlockAudio);
        document.removeEventListener('touchstart', unlockAudio);
    };

    document.addEventListener('click', unlockAudio);
    document.addEventListener('touchstart', unlockAudio);
});

/* BLINK */
function startBlink() {
    document.querySelectorAll('.order-card[data-status="primljena"]').forEach(card => {
        card.classList.add('blink');
    });
}

function stopBlink() {
    document.querySelectorAll('.order-card').forEach(card => {
        card.classList.remove('blink');
    });
}

/* SOUND */
function startSoundLoop() {
    if (soundInterval) return;

    orderSound.currentTime = 0;

    orderSound.play().catch(() => {
        console.log("Audio blocked - waiting for interaction");
    });

    soundInterval = setInterval(() => {
        orderSound.currentTime = 0;
        orderSound.play().catch(() => {});
    }, 4000);
}

function stopSoundLoop() {
    if (soundInterval) {
        clearInterval(soundInterval);
        soundInterval = null;
    }

    orderSound.pause();
    orderSound.currentTime = 0;
}

/* COUNTDOWN */
function startCountdowns() {

    countdownIntervals.forEach(i => clearInterval(i));
    countdownIntervals = [];

    document.querySelectorAll('.countdown').forEach(el => {

        const readyAt = new Date(el.dataset.readyAt);
        const lateBadge = el.closest('[data-countdown-box]')?.querySelector('.late-badge');
        const card = el.closest('.order-card');

        function tick() {
            const diff = Math.floor((readyAt - new Date()) / 1000);

            if (diff <= 0) {
                el.textContent = '00:00';
                el.classList.add('text-danger');
                if (lateBadge) lateBadge.classList.remove('d-none');
                if (card) card.classList.add('is-late');
                return;
            }

            const m = Math.floor(diff / 60);
            const s = diff % 60;

            el.textContent = `${m}:${s.toString().padStart(2, '0')}`;

            if (diff <= 120) el.classList.add('text-danger');
        }

        tick();
        countdownIntervals.push(setInterval(tick, 1000));
    });
}

/* REFRESH */
function refreshOrders() {
    fetch(location.href, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => r.text())
    .then(html => {

        const doc = new DOMParser().parseFromString(html, 'text/html');

        document.getElementById('waiting-column').innerHTML =
            doc.getElementById('waiting-column').innerHTML;

        document.getElementById('preparing-column').innerHTML =
            doc.getElementById('preparing-column').innerHTML;

        syncTabCounts();
        startCountdowns();

        const waiting = document.querySelectorAll(
            '#waiting-column .order-card[data-status="primljena"]'
        );

        if (waiting.length > 0) {
            startBlink();
            startSoundLoop();
        } else {
            stopBlink();
            stopSoundLoop();
        }
    })
    .catch(err => {
        console.log("Greška pri osvežavanju:", err);
    });
}

/* MOBILNI TABOVI: brojači prate kolone (osvežavaju se zajedno sa porudžbinama) */
function syncTabCounts() {
    ['waiting', 'preparing'].forEach(name => {
        const count = document.querySelector(`[data-kds-col="${name}"] [data-kds-count]`);
        const tabCount = document.querySelector(`[data-kds-tab-count="${name}"]`);
        if (count && tabCount) tabCount.textContent = count.dataset.kdsCount;
    });
}

document.addEventListener('click', function (e) {
    const tab = e.target.closest('[data-kds-tab]');
    if (!tab) return;

    document.querySelector('.kds-board').dataset.kdsActive = tab.dataset.kdsTab;
    document.querySelectorAll('[data-kds-tab]').forEach(btn => {
        const active = btn === tab;
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });
});

/* CLICK HANDLER */
document.addEventListener('click', function (e) {

    const acceptBtn = e.target.closest('.open-accept-modal');
    if (acceptBtn) {
        selectedOrderId = acceptBtn.dataset.id;
        new bootstrap.Modal(document.getElementById('acceptOrderModal')).show();

        stopBlink();
        stopSoundLoop();
        return;
    }

    const rejectBtn = e.target.closest('.open-reject-modal');
    if (rejectBtn) {
        document.getElementById('rejectOrderId').value = rejectBtn.dataset.id;
        document.getElementById('rejectReason').value = '';
        document.getElementById('rejectCustomReason').value = '';

        new bootstrap.Modal(document.getElementById('rejectOrderModal')).show();
        return;
    }

    const prepBtn = e.target.closest('.prep-time-btn');
    if (prepBtn) {
        const minutes = parseInt(prepBtn.dataset.minutes);

        fetch(`/admin/orders/${selectedOrderId}/accept`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrf,
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify({ minutes })
        })
        .then(() => {
            // OVDE JE KLJUČ – zatvori modal
            const modal = bootstrap.Modal.getInstance(
                document.getElementById('acceptOrderModal')
            );

            if (modal) {
                modal.hide();
            }

            refreshOrders();
        });

        return;
    }


    // Dostava: "Spremno za dostavu" → izbor vremena dostave
    const deliveryBtn = e.target.closest('.open-delivery-modal');
    if (deliveryBtn) {
        selectedOrderId = deliveryBtn.dataset.id;
        new bootstrap.Modal(document.getElementById('deliveryTimeModal')).show();
        return;
    }

    const deliveryTimeBtn = e.target.closest('.delivery-time-btn');
    if (deliveryTimeBtn) {
        const minutes = parseInt(deliveryTimeBtn.dataset.minutes);

        fetch(`/admin/orders/${selectedOrderId}/ready`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrf,
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify({ minutes })
        })
        .then(() => {
            const modal = bootstrap.Modal.getInstance(document.getElementById('deliveryTimeModal'));
            if (modal) {
                modal.hide();
            }

            refreshOrders();
        });

        return;
    }

    const readyBtn = e.target.closest('.mark-ready-btn');
    if (readyBtn) {
        const orderId = readyBtn.dataset.id;

        fetch(`/admin/orders/${orderId}/ready`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json'
            }
        }).then(() => refreshOrders());

        return;
    }
});

/* CONFIRM REJECT */
document.getElementById('confirmRejectBtn').addEventListener('click', function () {

    const orderId = document.getElementById('rejectOrderId').value;
    const reason = document.getElementById('rejectReason').value;
    const custom = document.getElementById('rejectCustomReason').value;

    if (!reason) {
        alert("Izaberite razlog odbijanja");
        return;
    }

    fetch(`/admin/orders/${orderId}/reject`, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': csrf,
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },
        body: JSON.stringify({
            reason: reason,
            custom_reason: custom
        })
    })
    .then(() => {
        bootstrap.Modal.getInstance(
            document.getElementById('rejectOrderModal')
        ).hide();

        refreshOrders();
    });
});

/* INIT */
document.addEventListener('DOMContentLoaded', () => {
    refreshOrders();
    setInterval(refreshOrders, 5000);
});
</script>
@endsection
