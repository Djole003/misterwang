@extends('admin.layouts.admin')

@section('title', 'Podešavanja lokala')
@section('header-title', 'Podešavanja lokala')

@section('content')

{{-- Brza navigacija po sekcijama --}}
<nav class="mwa-tabs" aria-label="Sekcije podešavanja">
    <a href="#status"><i class="bi bi-power"></i> Status</a>
    <a href="#details"><i class="bi bi-shop"></i> Podaci i kontakt</a>
    <a href="#hours"><i class="bi bi-clock"></i> Radno vreme</a>
    <a href="#delivery"><i class="bi bi-scooter"></i> Dostava</a>
</nav>

{{-- ================= STATUS (ručno otvaranje/zatvaranje – postojeća funkcija) ================= --}}
<section class="mwa-panel mb-3" id="status">
    <div class="mwa-toggle-card">
        <div>
            <h2 class="mwa-panel__title mb-1"><i class="bi bi-power"></i> {{ $restaurant->name }}</h2>
            <div class="small text-muted">
                @if(! $manuallyOpen)
                    Ručno zatvoren – porudžbine se ne primaju bez obzira na radno vreme.
                @elseif($acceptingOrders)
                    Otvoren – trenutno prima porudžbine.
                @else
                    Otvoren, ali je trenutno van radnog vremena.
                @endif
            </div>
        </div>
        <form method="POST" action="{{ route('admin.restaurant.toggle') }}">
            @csrf
            <button type="submit" class="mwa-btn {{ $manuallyOpen ? 'mwa-btn--danger' : 'mwa-btn--success' }}">
                <i class="bi {{ $manuallyOpen ? 'bi-pause-circle' : 'bi-play-circle' }}"></i>
                {{ $manuallyOpen ? 'Zatvori lokal' : 'Otvori lokal' }}
            </button>
        </form>
    </div>
</section>

{{-- ================= PODACI I KONTAKT ================= --}}
<section class="mwa-panel mb-3" id="details">
    <h2 class="mwa-panel__title mb-3"><i class="bi bi-shop"></i> Podaci i kontakt</h2>
    <form method="POST" action="{{ route('admin.restaurant.settings.details') }}" class="row g-3">
        @csrf
        @method('PUT')

        <div class="col-md-6">
            <label for="name" class="form-label fw-semibold">Naziv lokala</label>
            <input type="text" id="name" name="name" maxlength="100" required class="form-control @error('name') is-invalid @enderror"
                   value="{{ old('name', $restaurant->name) }}">
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-6">
            <label for="address" class="form-label fw-semibold">Adresa</label>
            <input type="text" id="address" name="address" maxlength="255" required class="form-control @error('address') is-invalid @enderror"
                   value="{{ old('address', $contact->address ?? '') }}">
            @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4">
            <label for="phone" class="form-label fw-semibold">Telefon</label>
            <input type="tel" id="phone" name="phone" maxlength="30" required class="form-control @error('phone') is-invalid @enderror"
                   value="{{ old('phone', $contact->phone ?? '') }}" placeholder="064 123 4567">
            @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4">
            <label for="email" class="form-label fw-semibold">Email <small class="text-muted fw-normal">(opciono)</small></label>
            <input type="email" id="email" name="email" maxlength="255" class="form-control @error('email') is-invalid @enderror"
                   value="{{ old('email', $contact->email ?? '') }}">
            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4">
            <label for="working_hours" class="form-label fw-semibold">Radno vreme (tekst na sajtu)</label>
            <input type="text" id="working_hours" name="working_hours" maxlength="100" class="form-control @error('working_hours') is-invalid @enderror"
                   value="{{ old('working_hours', $contact->working_hours ?? '') }}" placeholder="npr. 10:00 – 23:00">
            @error('working_hours')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-text">Samo prikaz na kontakt stranici. Stvarno radno vreme je ispod.</div>
        </div>
        <div class="col-12">
            <button type="submit" class="btn btn-primary">Sačuvaj podatke</button>
        </div>
    </form>
</section>

{{-- ================= RADNO VREME ================= --}}
<section class="mwa-panel mb-3" id="hours">
    <h2 class="mwa-panel__title mb-1"><i class="bi bi-clock"></i> Radno vreme</h2>
    <p class="small text-muted mb-3">Porudžbine se primaju samo u ovom vremenu. Zatvaranje posle ponoći je dozvoljeno (npr. 18:00 – 02:00 znači do 02:00 sledećeg dana).</p>

    <form method="POST" action="{{ route('admin.restaurant.settings.hours') }}">
        @csrf
        @method('PUT')

        <div class="table-responsive">
            <table class="mwa-table mwa-hours-table">
                <thead>
                    <tr>
                        <th>Dan</th>
                        <th>Otvara se</th>
                        <th>Zatvara se</th>
                        <th>Ne radi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($days as $day => $label)
                        @php
                            $row = $hours->get($day);
                            $isClosed = old("hours.$day.closed", $row ? ! $row->otvara_se : true);   // dan bez zapisa = ne radi (kao i do sada)
                        @endphp
                        <tr data-hours-row>
                            <td class="fw-semibold">{{ $label }}</td>
                            <td>
                                <input type="time" name="hours[{{ $day }}][opens]" class="form-control form-control-sm @error("hours.$day.opens") is-invalid @enderror"
                                       value="{{ old("hours.$day.opens", $row && $row->otvara_se ? substr($row->otvara_se, 0, 5) : '') }}" aria-label="{{ $label }} – otvara se">
                                @error("hours.$day.opens")<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </td>
                            <td>
                                <input type="time" name="hours[{{ $day }}][closes]" class="form-control form-control-sm @error("hours.$day.closes") is-invalid @enderror"
                                       value="{{ old("hours.$day.closes", $row && $row->zatvara_se ? substr($row->zatvara_se, 0, 5) : '') }}" aria-label="{{ $label }} – zatvara se">
                                @error("hours.$day.closes")<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </td>
                            <td>
                                <input type="hidden" name="hours[{{ $day }}][closed]" value="0">
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" name="hours[{{ $day }}][closed]" value="1"
                                           data-closed-toggle @checked($isClosed) aria-label="{{ $label }} – ne radi">
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <button type="submit" class="btn btn-primary mt-3">Sačuvaj radno vreme</button>
    </form>
</section>

{{-- ================= DOSTAVA ================= --}}
<section class="mwa-panel" id="delivery">
    <h2 class="mwa-panel__title mb-1"><i class="bi bi-scooter"></i> Dostava</h2>
    <p class="small text-muted mb-3">Cena i minimalni iznos po zoni. Granice zona (mapa) se ne menjaju ovde.</p>

    <form method="POST" action="{{ route('admin.restaurant.settings.delivery') }}">
        @csrf
        @method('PUT')

        <div class="form-check form-switch mb-3">
            <input type="hidden" name="charges_delivery" value="0">
            <input class="form-check-input" type="checkbox" role="switch" id="charges_delivery" name="charges_delivery" value="1"
                   @checked(old('charges_delivery', $restaurant->charges_delivery))>
            <label class="form-check-label fw-semibold" for="charges_delivery">Lokal naplaćuje dostavu (cena iz zone)</label>
            <div class="form-text">Kad je isključeno, dostava je besplatna za kupca, a minimalni iznos zone i dalje važi.</div>
        </div>

        @if($zones->isEmpty())
            <p class="mwa-empty">Lokal još nema zone dostave.</p>
        @else
            <div class="table-responsive">
                <table class="mwa-table">
                    <thead>
                        <tr>
                            <th>Zona</th>
                            <th>Cena dostave (RSD)</th>
                            <th>Minimalni iznos (RSD)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($zones as $zone)
                            <tr>
                                <td class="fw-semibold">{{ $zone->name }}</td>
                                <td>
                                    <input type="number" name="zones[{{ $zone->id }}][price]" min="0" max="100000" step="1" required
                                           class="form-control form-control-sm mwa-sort-input @error("zones.{$zone->id}.price") is-invalid @enderror"
                                           value="{{ old("zones.{$zone->id}.price", (int) $zone->price) }}" aria-label="{{ $zone->name }} – cena dostave">
                                    @error("zones.{$zone->id}.price")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </td>
                                <td>
                                    <input type="number" name="zones[{{ $zone->id }}][minimum]" min="0" max="1000000" step="1" required
                                           class="form-control form-control-sm mwa-sort-input @error("zones.{$zone->id}.minimum") is-invalid @enderror"
                                           value="{{ old("zones.{$zone->id}.minimum", (int) $zone->minimum_amount) }}" aria-label="{{ $zone->name }} – minimalni iznos">
                                    @error("zones.{$zone->id}.minimum")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <button type="submit" class="btn btn-primary mt-3">Sačuvaj dostavu</button>
    </form>
</section>
@endsection

@section('scripts')
<script>
// "Ne radi" isključuje polja za vreme tog dana (server svakako proverava unos)
document.querySelectorAll('[data-hours-row]').forEach(row => {
    const toggle = row.querySelector('[data-closed-toggle]');
    const inputs = row.querySelectorAll('input[type="time"]');
    const sync = () => inputs.forEach(input => { input.disabled = toggle.checked; });
    toggle.addEventListener('change', sync);
    sync();
});
</script>
@endsection
