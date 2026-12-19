@extends('admin.layouts.admin')

@section('title', 'Izmena proizvoda')
@section('header-title', 'Izmena proizvoda')
@section('content')
<div class="mwa-panel" style="max-width: 760px;">
    <h2 class="mwa-panel__title mb-3">Izmeni proizvod (zajednički katalog)</h2>

    <form action="{{ route('admin.products.update', $product->id) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <label for="name" class="form-label fw-semibold d-block">Naziv proizvoda</label>
        <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $product->name) }}" required maxlength="255">
        @error('name')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror

        <label for="description" class="form-label fw-semibold d-block mt-3">Opis</label>
        <textarea name="description" id="description" class="form-control @error('description') is-invalid @enderror" rows="4">{{ old('description', $product->description) }}</textarea>
        @error('description')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror

        <label for="price_delivery" class="form-label fw-semibold d-block mt-3">Cena za dostavu (RSD, bez popusta)</label>
        <input type="number" name="price_delivery" id="price_delivery" class="form-control @error('price_delivery') is-invalid @enderror" value="{{ old('price_delivery', $product->price_delivery) }}" min="0" step="0.01" required>
        @error('price_delivery')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror

        <label for="price_takeaway" class="form-label fw-semibold d-block mt-3">Cena za preuzimanje (RSD, bez popusta)</label>
        <input type="number" name="price_takeaway" id="price_takeaway" class="form-control @error('price_takeaway') is-invalid @enderror" value="{{ old('price_takeaway', $product->price_takeaway) }}" min="0" step="0.01" required>
        @error('price_takeaway')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror

        <label for="category_id" class="form-label fw-semibold d-block mt-3">Kategorija</label>
        <select name="category_id" id="category_id" class="form-control @error('category_id') is-invalid @enderror" required>
            @foreach($categories as $category)
                <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
        @error('category_id')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror

        <div class="form-label fw-semibold d-block mt-3">Opcije u modalu</div>
        @foreach(['has_size' => 'Veličina (mala/velika)', 'has_sos' => 'Izbor sosa', 'has_meat' => 'Izbor mesa', 'has_rice_option' => 'Mešanje pirinča', 'has_spice_level' => 'Izbor ljutine (obavezan)', 'spice_allows_none' => 'Ljutina nudi i „Neljuto“'] as $field => $label)
            <div class="form-check">
                <input type="hidden" name="{{ $field }}" value="0">
                <input class="form-check-input" type="checkbox" name="{{ $field }}" id="{{ $field }}" value="1" @checked(old($field, $product->{$field}))>
                <label class="form-check-label" for="{{ $field }}">{{ $label }}</label>
            </div>
        @endforeach

        <label for="image" class="form-label fw-semibold d-block mt-3">Promeni sliku proizvoda (opciono)</label>
        @if($product->image_path)
            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="d-block rounded mb-2" style="max-width:180px;max-height:140px;object-fit:cover;">
        @endif
        <input type="file" name="image" id="image" class="form-control @error('image') is-invalid @enderror" accept="image/*">
        @error('image')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror

        <div class="mt-4">
            <button type="submit" class="btn btn-primary">Sačuvaj izmene</button>
            <a href="{{ route('admin.products.index') }}" class="btn btn-outline-secondary">Nazad</a>
        </div>
    </form>
</div>
@endsection