@php
    /** Cena u formatu "1.290 RSD" */
    $rsd = fn ($value) => number_format((float) $value, 0, ',', '.').' RSD';

    $isDelivery = $orderType === 'delivery';
    $authUser = auth()->user();
@endphp
<!DOCTYPE html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Završetak porudžbine – Mister Wang</title>

    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#1c1c1e">
    <link rel="icon" type="image/png" href="{{ asset('assets/logo.png') }}">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="{{ asset('css/order-app.css') }}?v={{ filemtime(public_path('css/order-app.css')) }}" rel="stylesheet">
</head>

<body class="mw-body mw-checkout-page">

@if(!empty($openingMessage))
    <div class="mw-banner mw-banner--closed" role="alert">
        <i class="bi bi-clock-history me-1"></i> {{ $openingMessage }}
    </div>
@endif

{{-- ================= HEADER ================= --}}
<header class="mw-header">
    <div class="container mw-header__inner">
        <a href="{{ route('index') }}" class="mw-brand" aria-label="Mister Wang – početna">
            <img src="{{ asset('assets/logo.png') }}" alt="" class="mw-brand__logo">
            <span class="mw-brand__name">Mister Wang</span>
        </a>

        <a href="{{ route('index') }}" class="mw-pill">
            <i class="bi bi-arrow-left"></i>
            <span class="mw-pill__text">Nazad na jelovnik</span>
        </a>
    </div>
</header>

<main class="container mw-checkout">

    <div class="mw-checkout__head">
        <div>
            <h1 class="mw-checkout__title">Završetak porudžbine</h1>
            <p class="mw-checkout__meta">
                <span class="mw-checkout__type">
                    <i class="bi {{ $isDelivery ? 'bi-scooter' : 'bi-bag' }}"></i>
                    {{ $isDelivery ? 'Dostava' : 'Lično preuzimanje' }}
                </span>
                @if($restaurant)
                    <span><i class="bi bi-geo-alt"></i> {{ $restaurant->name }}</span>
                @endif
                <a href="{{ route('index') }}" class="mw-checkout__change">Promeni</a>
            </p>
        </div>
    </div>

    {{-- Poruke: greške sa servera (validacija, zona, minimum) i ostale poruke --}}
    @if($errors->any() || session('error'))
        <div class="mw-alert mw-alert--error" role="alert">
            <i class="bi bi-exclamation-circle-fill"></i>
            <div>
                <strong>Porudžbina nije poslata</strong>
                <ul>
                    @if(session('error'))
                        <li>{{ session('error') }}</li>
                    @endif
                    @foreach($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @if(session('success'))
        <div class="mw-alert mw-alert--success" role="status">
            <i class="bi bi-check-circle-fill"></i>
            <div>{{ session('success') }}</div>
        </div>
    @endif

    <form action="{{ route('order.submit') }}" method="POST" class="mw-checkout__grid" id="checkoutForm">
        @csrf
        {{-- Jednokratni token: isti obrazac poslat dva puta ne pravi drugu porudžbinu --}}
        <input type="hidden" name="order_token" value="{{ \Illuminate\Support\Str::uuid() }}">

        {{-- ================= LEVO: PODACI ================= --}}
        <div class="mw-checkout__main">

            <section class="mw-panel">
                <h2 class="mw-panel__title"><span class="mw-panel__step">1</span> Kontakt podaci</h2>

                <div class="row g-3">
                    <div class="{{ $isDelivery ? 'col-md-6' : 'col-12' }}">
                        <label for="ime" class="mw-label">Ime i prezime <span class="mw-req">*</span></label>
                        <input type="text" name="ime" id="ime" required autocomplete="name"
                               class="form-control mw-input @error('ime') is-invalid @enderror"
                               value="{{ old('ime', $authUser->name ?? '') }}" placeholder="npr. Marko Marković">
                        @error('ime')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    @if($isDelivery)
                        <div class="col-md-6">
                            <label for="telefon" class="mw-label">Broj telefona <span class="mw-req">*</span></label>
                            <input type="tel" name="telefon" id="telefon" required autocomplete="tel"
                                   class="form-control mw-input @error('telefon') is-invalid @enderror"
                                   value="{{ old('telefon', $authUser->telefon ?? '') }}" placeholder="06x xxx xxxx">
                            @error('telefon')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    @endif
                </div>

                @unless($isDelivery)
                    <p class="mw-hint mt-3 mb-0">
                        <i class="bi bi-info-circle"></i>
                        Porudžbinu preuzimate u lokalu{{ $restaurant ? ' '.$restaurant->name : '' }}. Javićemo vam kada bude spremna.
                    </p>
                @endunless
            </section>

            @if($isDelivery)
                <section class="mw-panel">
                    <h2 class="mw-panel__title"><span class="mw-panel__step">2</span> Adresa dostave</h2>

                    <label for="addressInput" class="mw-label">Ulica i broj <span class="mw-req">*</span></label>
                    <div class="mw-address">
                        <input type="text" name="adresa" id="addressInput" required autocomplete="street-address"
                               class="form-control mw-input @error('adresa') is-invalid @enderror"
                               value="{{ old('adresa', $authUser->adresa ?? '') }}" placeholder="npr. Požeška 83, stan 5">
                        <button type="button" id="confirmAddressBtn" class="btn mw-btn-outline">
                            <i class="bi bi-geo-alt"></i> Proveri
                        </button>
                    </div>
                    @error('adresa')
                        <div class="mw-field-error">{{ $message }}</div>
                    @enderror
                    <p class="mw-hint">Adresu proveravamo automatski dok kucate – tako vidimo zonu i cenu dostave.</p>

                    <div id="delivery-info" class="mw-zone d-none" aria-live="polite">
                        <div class="mw-zone__row">
                            <span><i class="bi bi-check-circle-fill"></i> Dostavljamo u zonu <strong id="zone-name"></strong></span>
                        </div>
                        <div class="mw-zone__facts">
                            <span>Dostava: <strong><span id="delivery-price"></span> RSD</strong></span>
                            <span>Minimum: <strong><span id="zone-minimum"></span> RSD</strong></span>
                        </div>
                        <div id="minimum-warning" class="mw-zone__warning d-none"></div>
                    </div>

                    <div id="delivery-error" class="mw-alert mw-alert--error mw-alert--inline d-none" role="alert"></div>

                    @error('minimum')
                        <div class="mw-alert mw-alert--error mw-alert--inline">{{ $message }}</div>
                    @enderror

                    <input type="hidden" name="delivery_price" id="delivery_price" value="0">
                </section>
            @endif

            <section class="mw-panel">
                <h2 class="mw-panel__title"><span class="mw-panel__step">{{ $isDelivery ? 3 : 2 }}</span> Napomena <small>(opciono)</small></h2>
                <textarea name="napomena" id="napomena" rows="3" maxlength="500"
                          class="form-control mw-input" placeholder="npr. zvono ne radi, pozovite kad stignete">{{ old('napomena') }}</textarea>
            </section>
        </div>

        {{-- ================= DESNO: PREGLED PORUDŽBINE ================= --}}
        <aside class="mw-checkout__aside">
            <section class="mw-panel mw-summary">
                <div class="mw-summary__head">
                    <h2 class="mw-panel__title mb-0">Vaša porudžbina</h2>
                    <a href="{{ route('index') }}" class="mw-link-btn">Izmeni</a>
                </div>

                <ul class="mw-summary__items">
                    @foreach($cartView['items'] as $item)
                        <li class="mw-summary__item">
                            <div class="mw-summary__thumb">
                                @if($item['image_url'])
                                    <img src="{{ $item['image_url'] }}" alt="" loading="lazy">
                                @endif
                                <span class="mw-summary__qty">{{ $item['quantity'] }}×</span>
                            </div>
                            <div class="mw-summary__info">
                                <div class="mw-summary__name">{{ $item['name'] }}</div>
                                @if($item['options'] !== [])
                                    <div class="mw-summary__options">{{ implode(' · ', $item['options']) }}</div>
                                @endif
                                @if($item['notes'] !== '')
                                    <div class="mw-summary__notes">„{{ $item['notes'] }}”</div>
                                @endif
                            </div>
                            <div class="mw-summary__price">{{ $rsd($item['line_total']) }}</div>
                        </li>
                    @endforeach
                </ul>

                <dl class="mw-summary__totals">
                    <div>
                        <dt>Proizvodi</dt>
                        <dd id="productsTotal">{{ $rsd($productsTotal) }}</dd>
                    </div>
                    @if($cartView['discount_total'] > 0)
                        <div class="mw-summary__saving">
                            <dt>Ušteda (akcija)</dt>
                            <dd>−{{ $rsd($cartView['discount_total']) }}</dd>
                        </div>
                    @endif
                    @if($isDelivery)
                        <div id="deliveryRow" class="d-none">
                            <dt>Dostava</dt>
                            <dd>+ <span id="deliveryRowPrice">0</span> RSD</dd>
                        </div>
                        <div id="deliveryPendingRow">
                            <dt>Dostava</dt>
                            <dd class="text-muted">posle provere adrese</dd>
                        </div>
                    @endif
                    <div class="mw-summary__grand">
                        <dt>Ukupno za plaćanje</dt>
                        <dd><span id="grandTotal">{{ number_format($productsTotal, 0, ',', '.') }}</span> RSD</dd>
                    </div>
                </dl>

                <button type="submit" id="submitOrderBtn" class="btn mw-btn-primary mw-summary__submit js-submit-order"
                        {{ $isDelivery ? 'disabled' : '' }}>
                    Potvrdi porudžbinu
                </button>
                <p class="mw-summary__fine">
                    @if($isDelivery)
                        Dugme postaje aktivno kada potvrdimo da dostavljamo na vašu adresu.
                    @else
                        Plaćanje pri preuzimanju u lokalu.
                    @endif
                </p>
            </section>
        </aside>

        {{-- Telefon: ukupno i potvrda uvek pri dnu ekrana --}}
        <div class="mw-checkout__bar">
            <div>
                <small>Ukupno</small>
                <strong><span class="js-grand-total">{{ number_format($productsTotal, 0, ',', '.') }}</span> RSD</strong>
            </div>
            <button type="submit" class="btn mw-btn-primary js-submit-order" {{ $isDelivery ? 'disabled' : '' }}>
                Potvrdi porudžbinu
            </button>
        </div>
    </form>
</main>

<script>
// Sprečava dvostruko slanje porudžbine
document.getElementById('checkoutForm').addEventListener('submit', function () {
    document.querySelectorAll('.js-submit-order').forEach(btn => {
        btn.disabled = true;
        btn.innerText = 'Šaljemo porudžbinu…';
    });
});
</script>

@if($isDelivery)
<script>
const confirmBtn = document.getElementById('confirmAddressBtn');
const submitButtons = document.querySelectorAll('.js-submit-order');
const addressInput = document.getElementById('addressInput');

const zoneBox = document.getElementById('delivery-info');
const zoneName = document.getElementById('zone-name');
const zoneMinimum = document.getElementById('zone-minimum');
const minimumWarning = document.getElementById('minimum-warning');

const deliveryPriceBox = document.getElementById('delivery-price');
const deliveryPriceInput = document.getElementById('delivery_price');
const errorBox = document.getElementById('delivery-error');

const productsTotal = {{ (float) $productsTotal }};
const grandTotalBoxes = [document.getElementById('grandTotal'), ...document.querySelectorAll('.js-grand-total')];
const deliveryRow = document.getElementById('deliveryRow');
const deliveryPendingRow = document.getElementById('deliveryPendingRow');
const deliveryRowPrice = document.getElementById('deliveryRowPrice');

const numberFormat = new Intl.NumberFormat('sr-RS', { maximumFractionDigits: 0 });
const formatNumber = value => numberFormat.format(Math.round(Number(value) || 0));

function setSubmitEnabled(enabled) {
    submitButtons.forEach(btn => { btn.disabled = !enabled; });
}

function setGrandTotal(value) {
    grandTotalBoxes.forEach(box => { if (box) box.innerText = formatNumber(value); });
}

// Provera zone: na dugme ili automatski 800ms posle poslednjeg kucanja (ne na svaki taster),
// samo za adrese od bar 6 znakova i samo ako se adresa promenila od poslednje provere.
const MIN_ADDRESS_LENGTH = 6;
const DEBOUNCE_MS = 800;
let debounceTimer = null;
let lastCheckedAddress = null;
let checkInFlight = false;

addressInput.addEventListener('input', () => {
    clearTimeout(debounceTimer);

    // Adresa je promenjena → mora ponovo da se proveri pre slanja
    setSubmitEnabled(false);

    debounceTimer = setTimeout(() => checkAddress(false), DEBOUNCE_MS);
});

confirmBtn.addEventListener('click', () => {
    clearTimeout(debounceTimer);
    checkAddress(true);
});

if (addressInput.value.trim().length >= MIN_ADDRESS_LENGTH) {
    checkAddress(false);
}

function showZoneError(message) {
    zoneBox.classList.add('d-none');
    errorBox.classList.remove('d-none');
    errorBox.innerText = message;
    addressInput.classList.add('is-invalid');

    deliveryRow.classList.add('d-none');
    deliveryPendingRow.classList.remove('d-none');
    setGrandTotal(productsTotal);
    setSubmitEnabled(false);
}

function checkAddress(force) {
    const address = addressInput.value.trim();

    if (address.length < MIN_ADDRESS_LENGTH) {
        if (force) {
            showZoneError('Unesite punu adresu (ulica i broj).');
        }
        return;
    }

    if (checkInFlight || (!force && address === lastCheckedAddress)) {
        return;
    }

    checkInFlight = true;
    lastCheckedAddress = address;
    confirmBtn.disabled = true;

    fetch("{{ route('delivery.zone.check') }}", {
        method: "POST",
        headers: {
            "X-CSRF-TOKEN": "{{ csrf_token() }}",
            "Content-Type": "application/json",
            "Accept": "application/json"
        },
        body: JSON.stringify({ address: address })
    })
    .then(res => res.json())
    .then(data => {
        // Odgovor za staru adresu (korisnik je u međuvremenu kucao) – ignoriši
        if (addressInput.value.trim() !== address) {
            return;
        }

        if (data.success) {
            zoneBox.classList.remove('d-none');
            errorBox.classList.add('d-none');
            addressInput.classList.remove('is-invalid');

            zoneName.innerText = data.zone;
            deliveryPriceBox.innerText = formatNumber(data.price);
            deliveryPriceInput.value = data.price;
            zoneMinimum.innerText = formatNumber(data.minimum);

            deliveryRow.classList.remove('d-none');
            deliveryPendingRow.classList.add('d-none');
            deliveryRowPrice.innerText = formatNumber(data.price);

            setGrandTotal(productsTotal + parseInt(data.price));

            if (productsTotal < data.minimum) {
                const diff = data.minimum - productsTotal;

                minimumWarning.classList.remove('d-none');
                minimumWarning.innerText =
                    "Za ovu zonu potrebno je dodati još " + formatNumber(diff) +
                    " RSD proizvoda do minimalnog iznosa.";

                setSubmitEnabled(false);
            } else {
                minimumWarning.classList.add('d-none');
                setSubmitEnabled(true);
            }
        } else {
            showZoneError(data.message || 'Ne vršimo dostavu na ovu adresu.');
        }
    })
    .catch(() => {
        // npr. 429 bez JSON-a ili prekid mreže – dozvoli ponovni pokušaj iste adrese
        lastCheckedAddress = null;
        showZoneError('Provera adrese trenutno nije uspela. Pokušajte ponovo.');
    })
    .finally(() => {
        checkInFlight = false;
        confirmBtn.disabled = false;

        // Ako je korisnik u međuvremenu promenio adresu, proveri novu
        if (addressInput.value.trim() !== lastCheckedAddress) {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => checkAddress(false), DEBOUNCE_MS);
        }
    });
}
</script>
@endif
</body>
</html>
