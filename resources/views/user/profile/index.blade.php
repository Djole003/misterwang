@extends('layouts.site')

@section('content')
@php $passwordErrors = $errors->updatePassword; @endphp


<div class="mw-orders-page">
<div class="container mw-orders mw-profile">

    <div class="mw-orders__head">
        <h1 class="mw-orders__title">Moj profil</h1>
    </div>

    @include('user.partials.account-tabs')

    {{-- ================= PODACI NALOGA ================= --}}
    <section class="mw-panel">
        <h2 class="mw-panel__title"><i class="bi bi-person-circle"></i> Podaci naloga</h2>
        <dl class="mw-profile__data">
            <div>
                <dt>Ime</dt>
                <dd>{{ $user->name }}</dd>
            </div>
            <div>
                <dt>Email</dt>
                <dd>{{ $user->email }}</dd>
            </div>
        </dl>
    </section>

    {{-- ================= PROMENA LOZINKE ================= --}}
    <section class="mw-panel" id="lozinka">
        <h2 class="mw-panel__title"><i class="bi bi-key"></i> Promena lozinke</h2>

        @if(session('status') === 'password-updated')
            <div class="mw-alert mw-alert--success" role="status">
                <i class="bi bi-check-circle-fill"></i> <span>Lozinka je uspešno promenjena.</span>
            </div>
        @endif

        @if($passwordErrors->any())
            <div class="mw-alert mw-alert--error" role="alert">
                <i class="bi bi-exclamation-circle-fill"></i> <span>Lozinka nije promenjena. Proverite označena polja.</span>
            </div>
        @endif

        {{-- Postojeća Breeze ruta: proverava trenutnu lozinku i menja lozinku samo prijavljenom korisniku --}}
        <form method="POST" action="{{ route('password.update') }}" class="mw-profile__form" novalidate>
            @csrf
            @method('PUT')

            <div class="mb-3">
                <label for="current_password" class="mw-label">Trenutna lozinka <span class="mw-req">*</span></label>
                <input type="password" id="current_password" name="current_password" required autocomplete="current-password"
                       class="form-control mw-input {{ $passwordErrors->has('current_password') ? 'is-invalid' : '' }}"
                       @if($passwordErrors->has('current_password')) aria-describedby="current_password_error" aria-invalid="true" @endif>
                @if($passwordErrors->has('current_password'))
                    <div class="mw-field-error" id="current_password_error">{{ $passwordErrors->first('current_password') }}</div>
                @endif
            </div>

            <div class="mb-3">
                <label for="password" class="mw-label">Nova lozinka <span class="mw-req">*</span></label>
                <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password"
                       class="form-control mw-input {{ $passwordErrors->has('password') ? 'is-invalid' : '' }}"
                       aria-describedby="password_hint{{ $passwordErrors->has('password') ? ' password_error' : '' }}"
                       @if($passwordErrors->has('password')) aria-invalid="true" @endif>
                <p class="mw-hint" id="password_hint">Najmanje 8 karaktera.</p>
                @if($passwordErrors->has('password'))
                    <div class="mw-field-error" id="password_error">{{ $passwordErrors->first('password') }}</div>
                @endif
            </div>

            <div class="mb-4">
                <label for="password_confirmation" class="mw-label">Potvrda nove lozinke <span class="mw-req">*</span></label>
                <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" autocomplete="new-password"
                       class="form-control mw-input">
            </div>

            <button type="submit" class="btn mw-btn-primary"><i class="bi bi-check2 me-1"></i> Promeni lozinku</button>
        </form>
    </section>

</div>
</div>
@endsection
