@extends('admin.layouts.admin')

@section('title', 'Proizvodi')
@section('header-title', 'Proizvodi')

@php
    $rsd = fn ($value) => number_format((float) $value, 0, ',', '.').' RSD';
    $hasFilters = collect($filters)->filter(fn ($value) => $value !== null && $value !== '')->isNotEmpty();
@endphp

@section('content')

<div class="mwa-panel mb-3">
    <div class="mwa-panel__head mb-2">
        <div>
            <h2 class="mwa-panel__title">Zajednički katalog proizvoda</h2>
            <div class="small text-muted">
                @if($restaurant)
                    Lokalne cene i dostupnost se odnose na lokal <strong>{{ $restaurant->name }}</strong>. Prazna lokalna cena = koristi se cena iz kataloga.
                @else
                    Izaberite lokal u header-u da biste menjali lokalne cene i dostupnost.
                @endif
            </div>
        </div>
        {{-- Katalog važi za sve lokale – menja ga samo centralni administrator (provereno i na serveru) --}}
        @if($canEditCatalog)
            <a href="{{ route('admin.products.create') }}" class="btn btn-primary text-nowrap"><i class="bi bi-plus-lg"></i> Dodaj proizvod</a>
        @endif
    </div>

    @unless($canEditCatalog)
        <div class="mwa-alert mb-3" style="background:#f1ece4;">
            <i class="bi bi-info-circle"></i>
            <span>Naziv, opis, sliku i kategoriju uređuje centralni administrator. Vi menjate cenu i dostupnost za svoj lokal.</span>
        </div>
    @endunless

    {{-- Pretraga i filteri --}}
    <form method="GET" action="{{ route('admin.products.index') }}" class="mwa-filters__row" role="search">
        <div class="mwa-filters__search mb-0 flex-grow-1" style="min-width:220px;">
            <i class="bi bi-search"></i>
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Pretraži po nazivu" maxlength="100" aria-label="Pretraga proizvoda">
        </div>
        <select name="category" class="form-select" aria-label="Kategorija">
            <option value="">Sve kategorije</option>
            @foreach($categories as $category)
                <option value="{{ $category->id }}" @selected((int) ($filters['category'] ?? 0) === $category->id)>
                    {{ $category->name }}{{ $category->is_active ? '' : ' (neaktivna)' }}
                </option>
            @endforeach
        </select>
        @if($restaurant)
            <select name="availability" class="form-select" aria-label="Dostupnost">
                <option value="">Sva dostupnost</option>
                <option value="available" @selected(($filters['availability'] ?? '') === 'available')>Dostupni</option>
                <option value="unavailable" @selected(($filters['availability'] ?? '') === 'unavailable')>Nedostupni</option>
            </select>
        @endif
        <div class="mwa-filters__actions">
            <button type="submit" class="btn btn-primary"><i class="bi bi-funnel"></i> Primeni</button>
            @if($hasFilters)
                <a href="{{ route('admin.products.index') }}" class="btn btn-outline-secondary">Poništi</a>
            @endif
        </div>
    </form>
</div>

<section class="mwa-panel">
    <div class="small text-muted mb-2">Prikazano proizvoda: {{ $products->count() }}</div>

    @if($products->isEmpty())
        <p class="mwa-empty">Nema proizvoda za izabrane filtere.</p>
    @else
        <div class="table-responsive">
            <table class="mwa-table mwa-products-table">
                <thead>
                    <tr>
                        <th>Proizvod</th>
                        <th>Cena u katalogu</th>
                        @if($restaurant)
                            <th>Lokalna cena ({{ $restaurant->name }})</th>
                            <th>Dostupnost</th>
                        @endif
                        @if($canEditCatalog)
                            <th class="text-end">Katalog</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($products as $product)
                        @php $status = $statuses->get($product->id); @endphp
                        <tr>
                            <td>
                                <div class="mwa-product-cell">
                                    @if($product->image_path)
                                        <img src="{{ $product->image_url }}" alt="" loading="lazy">
                                    @else
                                        <span class="mwa-product-cell__placeholder"><i class="bi bi-image"></i></span>
                                    @endif
                                    <div>
                                        <div class="fw-semibold">{{ $product->name }}</div>
                                        <small class="text-muted">
                                            {{ $product->category->name ?? 'Bez kategorije' }}
                                            @if($product->category && ! $product->category->is_active)
                                                <span class="mwa-badge is-cancelled ms-1">kategorija neaktivna</span>
                                            @endif
                                        </small>
                                    </div>
                                </div>
                            </td>
                            <td class="small text-nowrap">
                                Dostava: {{ $rsd($product->price_delivery) }}<br>
                                Preuzimanje: {{ $rsd($product->price_takeaway) }}
                            </td>

                            @if($restaurant)
                                <td>
                                    <form method="POST" action="{{ route('admin.products.localPrice', $product) }}" class="mwa-local-price">
                                        @csrf
                                        @method('PATCH')
                                        <label class="visually-hidden" for="lpd{{ $product->id }}">Lokalna cena za dostavu</label>
                                        <input id="lpd{{ $product->id }}" type="number" name="price_delivery" min="0" max="100000" step="1"
                                               class="form-control form-control-sm" placeholder="{{ (int) $product->price_delivery }}"
                                               value="{{ $status && $status->price_delivery !== null ? (int) $status->price_delivery : '' }}" title="Dostava">
                                        <label class="visually-hidden" for="lpt{{ $product->id }}">Lokalna cena za preuzimanje</label>
                                        <input id="lpt{{ $product->id }}" type="number" name="price_takeaway" min="0" max="100000" step="1"
                                               class="form-control form-control-sm" placeholder="{{ (int) $product->price_takeaway }}"
                                               value="{{ $status && $status->price_takeaway !== null ? (int) $status->price_takeaway : '' }}" title="Preuzimanje">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary" title="Sačuvaj lokalnu cenu">
                                            <i class="bi bi-check-lg"></i>
                                        </button>
                                    </form>
                                    <small class="text-muted d-block mt-1">dostava / preuzimanje, bez popusta</small>
                                </td>
                                <td>
                                    @if(! $status)
                                        <button class="btn btn-sm btn-outline-secondary toggle-availability-btn" data-id="{{ $product->id }}" title="Proizvod još nije u ponudi lokala">
                                            Dodaj u ponudu
                                        </button>
                                    @else
                                        <button class="btn btn-sm toggle-availability-btn {{ $status->is_available ? 'btn-success' : 'btn-danger' }}" data-id="{{ $product->id }}">
                                            {{ $status->is_available ? 'Dostupno' : 'Nema na stanju' }}
                                        </button>
                                    @endif
                                </td>
                            @endif

                            @if($canEditCatalog)
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('admin.products.edit', $product->id) }}" class="btn btn-sm btn-outline-secondary">Izmeni</a>
                                    <form action="{{ route('admin.products.destroy', $product->id) }}" method="POST" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('Obrisati proizvod iz kataloga za SVE lokale?')">Obriši</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endsection

@section('scripts')
<script>
document.addEventListener('click', function (e) {
    const button = e.target.closest('.toggle-availability-btn');
    if (!button) return;

    // zaštita od duplog klika
    if (button.dataset.loading === '1') return;
    button.dataset.loading = '1';
    button.disabled = true;

    fetch(`/admin/products/${button.dataset.id}/toggle-availability`, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json'
        }
    })
    .then(r => r.json())
    .then(data => {
        if (typeof data.is_available === 'undefined') {
            alert('Neispravan odgovor sa servera');
            return;
        }

        button.classList.remove('btn-outline-secondary');
        button.classList.toggle('btn-success', data.is_available);
        button.classList.toggle('btn-danger', !data.is_available);
        button.textContent = data.is_available ? 'Dostupno' : 'Nema na stanju';
    })
    .catch(() => alert('Greška pri promeni statusa'))
    .finally(() => {
        button.disabled = false;
        button.dataset.loading = '0';
    });
});
</script>
@endsection
