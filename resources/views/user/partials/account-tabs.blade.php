{{-- Navigacija korisničke sekcije: Moje narudžbine / Moj profil --}}
<nav class="mw-account-tabs" aria-label="Moj nalog">
    <a href="{{ route('user.orders.index') }}" class="mw-account-tabs__link {{ request()->routeIs('user.orders.*') ? 'is-active' : '' }}"
       @if(request()->routeIs('user.orders.*')) aria-current="page" @endif>
        <i class="bi bi-receipt"></i> Moje narudžbine
    </a>
    <a href="{{ route('user.profile') }}" class="mw-account-tabs__link {{ request()->routeIs('user.profile') ? 'is-active' : '' }}"
       @if(request()->routeIs('user.profile')) aria-current="page" @endif>
        <i class="bi bi-person"></i> Moj profil
    </a>
</nav>
