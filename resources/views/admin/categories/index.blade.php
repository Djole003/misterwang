@extends('admin.layouts.admin')

@section('title', 'Kategorije')
@section('header-title', 'Kategorije')

@section('content')
<div class="mwa-panel mb-3">
    <div class="mwa-panel__head mb-2">
        <div>
            <h2 class="mwa-panel__title">Kategorije jelovnika</h2>
            <div class="small text-muted">Zajedničke za sve lokale. Redosled ovde = redosled na jelovniku. Neaktivna kategorija se ne prikazuje i njeni proizvodi ne mogu da se naruče.</div>
        </div>
        <a href="{{ route('admin.categories.create') }}" class="btn btn-primary text-nowrap"><i class="bi bi-plus-lg"></i> Dodaj kategoriju</a>
    </div>

    <form method="GET" action="{{ route('admin.categories.index') }}" class="mwa-filters__row" role="search">
        <div class="mwa-filters__search mb-0 flex-grow-1">
            <i class="bi bi-search"></i>
            <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="Pretraži kategorije" maxlength="100" aria-label="Pretraga kategorija">
        </div>
        <div class="mwa-filters__actions">
            <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Traži</button>
            @if($search !== '')
                <a href="{{ route('admin.categories.index') }}" class="btn btn-outline-secondary">Poništi</a>
            @endif
        </div>
    </form>
</div>

<section class="mwa-panel">
    @if($categories->isEmpty())
        <p class="mwa-empty">Nema kategorija.</p>
    @else
        <div class="table-responsive">
            <table class="mwa-table">
                <thead>
                    <tr>
                        <th>Redosled</th>
                        <th>Naziv</th>
                        <th>Slug</th>
                        <th>Status</th>
                        <th>Proizvoda</th>
                        <th class="text-end">Akcije</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($categories as $category)
                        <tr>
                            <td class="text-muted">{{ $category->sort_order }}</td>
                            <td class="fw-semibold">{{ $category->name }}</td>
                            <td><code>{{ $category->slug }}</code></td>
                            <td>
                                @if($category->is_active)
                                    <span class="mwa-badge is-done">Aktivna</span>
                                @else
                                    <span class="mwa-badge is-cancelled">Neaktivna</span>
                                @endif
                            </td>
                            <td>{{ $category->products_count }}</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.categories.edit', $category) }}" class="btn btn-sm btn-outline-secondary">Izmeni</a>

                                @if($category->products_count === 0)
                                    <form action="{{ route('admin.categories.destroy', $category) }}" method="POST" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('Obrisati kategoriju?')">Obriši</button>
                                    </form>
                                @else
                                    <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="Prvo prebacite proizvode u drugu kategoriju">Obriši</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endsection
