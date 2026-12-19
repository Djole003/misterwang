@extends('admin.layouts.admin')

@section('title', 'Novi proizvod')
@section('header-title', 'Novi proizvod')

@section('content')
<div class="mwa-panel" style="max-width: 760px;">
    <h2 class="mwa-panel__title mb-3">Dodaj proizvod u zajednički katalog</h2>

    <form action="{{ route('admin.products.store') }}" method="POST" enctype="multipart/form-data">
        @csrf

        <div class="mb-3">
            <label for="name" class="form-label">Naziv proizvoda</label>
            <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" required maxlength="255">
            @error('name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="description" class="form-label">Opis</label>
            <textarea name="description" class="form-control @error('description') is-invalid @enderror" rows="4">{{ old('description') }}</textarea>
            @error('description')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="price_delivery" class="form-label">Cena za dostavu (RSD, bez popusta)</label>
            <input type="number" name="price_delivery" id="price_delivery" class="form-control @error('price_delivery') is-invalid @enderror" value="{{ old('price_delivery') }}" min="0" step="0.01" required>
            @error('price_delivery')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="price_takeaway" class="form-label">Cena za preuzimanje (RSD, bez popusta)</label>
            <input type="number" name="price_takeaway" id="price_takeaway" class="form-control @error('price_takeaway') is-invalid @enderror" value="{{ old('price_takeaway') }}" min="0" step="0.01" required>
            @error('price_takeaway')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="category_id" class="form-label">Kategorija</label>
            <select name="category_id" id="category_id" class="form-select @error('category_id') is-invalid @enderror" required>
                <option value="">Izaberi kategoriju</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
            @error('category_id')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label class="form-label">Opcije u modalu</label>
            @foreach(['has_size' => 'Veličina (mala/velika)', 'has_sos' => 'Izbor sosa', 'has_meat' => 'Izbor mesa', 'has_rice_option' => 'Mešanje pirinča', 'has_spice_level' => 'Izbor ljutine (obavezan)', 'spice_allows_none' => 'Ljutina nudi i „Neljuto“'] as $field => $label)
                <div class="form-check">
                    <input type="hidden" name="{{ $field }}" value="0">
                    <input class="form-check-input" type="checkbox" name="{{ $field }}" id="{{ $field }}" value="1" @checked(old($field))>
                    <label class="form-check-label" for="{{ $field }}">{{ $label }}</label>
                </div>
            @endforeach
        </div>

        <div class="mb-3">
            <label for="image" class="form-label">Slika proizvoda (opciono)</label>
            <input type="file" name="image" class="form-control @error('image') is-invalid @enderror" accept="image/*">
            @error('image')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-success">Sačuvaj</button>
        <a href="{{ route('admin.products.index') }}" class="btn btn-secondary">Nazad</a>
    </form>
</div>
@endsection
