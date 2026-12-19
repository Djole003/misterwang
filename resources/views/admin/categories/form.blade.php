@extends('admin.layouts.admin')

@section('title', $category->exists ? 'Izmena kategorije' : 'Nova kategorija')
@section('header-title', $category->exists ? 'Izmena kategorije' : 'Nova kategorija')

@section('content')
<div class="mwa-panel" style="max-width: 560px;">
    <h2 class="mwa-panel__title mb-3">{{ $category->exists ? 'Izmeni kategoriju' : 'Dodaj kategoriju' }}</h2>

    <form action="{{ $category->exists ? route('admin.categories.update', $category) : route('admin.categories.store') }}" method="POST">
        @csrf
        @if($category->exists)
            @method('PUT')
        @endif

        <div class="mb-3">
            <label for="name" class="form-label fw-semibold">Naziv</label>
            <input type="text" name="name" id="name" maxlength="255" required
                   class="form-control @error('name') is-invalid @enderror"
                   value="{{ old('name', $category->name) }}">
            @error('name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="slug" class="form-label fw-semibold">Slug (u adresi i meniju)</label>
            <input type="text" name="slug" id="slug" maxlength="255"
                   class="form-control @error('slug') is-invalid @enderror"
                   value="{{ old('slug', $category->slug) }}"
                   placeholder="npr. jela-sa-mesom (prazno = iz naziva)">
            @error('slug')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
            @if($category->exists)
                <div class="form-text">Promena slug-a menja adresu kategorije na sajtu.</div>
            @endif
        </div>

        <div class="mb-3">
            <label for="sort_order" class="form-label fw-semibold">Redosled na jelovniku</label>
            <input type="number" name="sort_order" id="sort_order" min="0" max="100000" step="1"
                   class="form-control mwa-sort-input @error('sort_order') is-invalid @enderror"
                   value="{{ old('sort_order', $category->exists ? $category->sort_order : '') }}"
                   placeholder="{{ $category->exists ? '' : 'na kraj' }}">
            @error('sort_order')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
            <div class="form-text">Manji broj = više na jelovniku (npr. 10, 20, 30…). Prazno = na kraj.</div>
        </div>

        <div class="form-check form-switch mb-4">
            <input type="hidden" name="is_active" value="0">
            <input class="form-check-input" type="checkbox" role="switch" name="is_active" id="is_active" value="1"
                   @checked(old('is_active', $category->exists ? $category->is_active : true))>
            <label class="form-check-label" for="is_active">Aktivna (prikazuje se na jelovniku i može da se naruči)</label>
        </div>

        <button type="submit" class="btn btn-primary">Sačuvaj</button>
        <a href="{{ route('admin.categories.index') }}" class="btn btn-outline-secondary">Nazad</a>
    </form>
</div>
@endsection
