@extends('admin.layouts.admin')

@section('title', 'Promena lozinke')
@section('header-title', 'Promena lozinke')

@section('content')
@php $passwordErrors = $errors->updatePassword; @endphp

<section class="mwa-panel mwa-account">
    <h2 class="mwa-panel__title mb-1"><i class="bi bi-key"></i> Promena lozinke</h2>
    <p class="small text-muted mb-3">Menjate lozinku naloga <strong>{{ auth()->user()->email }}</strong>. Nova lozinka mora imati najmanje 8 karaktera.</p>

    @if(session('status') === 'password-updated')
        <div class="mwa-alert mwa-alert--success" role="status">
            <i class="bi bi-check-circle-fill"></i> <span>Lozinka je uspešno promenjena.</span>
        </div>
    @endif

    {{-- Postojeća Breeze ruta: proverava trenutnu lozinku i menja lozinku samo prijavljenom korisniku --}}
    <form method="POST" action="{{ route('password.update') }}" class="row g-3">
        @csrf
        @method('PUT')

        <div class="col-12">
            <label for="current_password" class="form-label fw-semibold">Trenutna lozinka</label>
            <input type="password" id="current_password" name="current_password" required autocomplete="current-password"
                   class="form-control {{ $passwordErrors->has('current_password') ? 'is-invalid' : '' }}">
            @if($passwordErrors->has('current_password'))
                <div class="invalid-feedback">{{ $passwordErrors->first('current_password') }}</div>
            @endif
        </div>

        <div class="col-md-6">
            <label for="password" class="form-label fw-semibold">Nova lozinka</label>
            <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password"
                   class="form-control {{ $passwordErrors->has('password') ? 'is-invalid' : '' }}">
            @if($passwordErrors->has('password'))
                <div class="invalid-feedback">{{ $passwordErrors->first('password') }}</div>
            @endif
        </div>

        <div class="col-md-6">
            <label for="password_confirmation" class="form-label fw-semibold">Potvrda nove lozinke</label>
            <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" autocomplete="new-password"
                   class="form-control">
        </div>

        <div class="col-12">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Promeni lozinku</button>
        </div>
    </form>
</section>
@endsection
