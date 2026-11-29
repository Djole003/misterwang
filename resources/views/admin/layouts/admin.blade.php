@php
    $adminUser = auth()->user();
    $isEditor = $adminUser?->role === 'editor';

    // Lokal iz sesije (admin: uvek njegov lokal; editor: izabran u header-u) – deli ga AppServiceProvider
    $adminRestaurant = $currentRestaurant ?? null;
    $adminRestaurantOpen = $adminRestaurant
        ? app(\App\Services\RestaurantStatusService::class)->isRestaurantOpen($adminRestaurant)
        : null;

    $pendingCount = $adminRestaurant
        ? \App\Models\Order::where('restaurant_id', $adminRestaurant->id)->where('status', 'primljena')->count()
        : 0;

    /*
     * Meni sadrži samo funkcionalnosti koje postoje.
     * [naziv, ruta, aktivne rute, ikonica, samo editor]
     */
    $menu = [
        'Pregled' => [
            ['Dashboard', 'admin.dashboard', ['admin.dashboard'], 'bi-speedometer2', false],
        ],
        'Porudžbine' => [
            ['Porudžbine uživo', 'admin.orders.index', ['admin.orders.index'], 'bi-bell', false],
            ['Sve porudžbine', 'admin.orders.history', ['admin.orders.history'], 'bi-search', false],
        ],
        'Meni' => [
            ['Proizvodi', 'admin.products.index', ['admin.products.*'], 'bi-egg-fried', false],
            ['Kategorije', 'admin.categories.index', ['admin.categories.*'], 'bi-grid', true],
        ],
        'Analitika' => [
            ['Izveštaji', 'admin.reports', ['admin.reports'], 'bi-graph-up', false],
        ],
        'Restoran' => [
            ['Podešavanja lokala', 'admin.restaurant.settings', ['admin.restaurant.settings*'], 'bi-shop', false],
        ],
        'Administracija' => [
            ['Korisnici', 'admin.users.index', ['admin.users.*'], 'bi-people', true],
        ],
        'Nalog' => [
            ['Promena lozinke', 'admin.account.password', ['admin.account.*'], 'bi-key', false],
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="sr">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Admin panel') – Mister Wang admin</title>

    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#1c1c1e">
    <link rel="icon" type="image/png" href="{{ asset('assets/logo.png') }}">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">

    {{-- Stilovi pojedinačnih stranica (tabele, kartice) + novi izgled panela --}}
    <link href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/admin-app.css') }}?v={{ filemtime(public_path('css/admin-app.css')) }}" rel="stylesheet">
</head>

<body class="mwa-body">

<div class="mwa-shell">

    {{-- ================= SIDEBAR ================= --}}
    <aside class="mwa-sidebar" id="mwaSidebar" aria-label="Admin meni">
        <div class="mwa-sidebar__brand">
            <img src="{{ asset('assets/logo.png') }}" alt="">
            <div>
                <strong>Mister Wang</strong>
                <small>{{ $isEditor ? 'Centralni administrator' : 'Admin panel' }}</small>
            </div>
            <button type="button" class="mwa-sidebar__close" data-mwa-sidebar-close aria-label="Zatvori meni">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <nav class="mwa-nav">
            @foreach($menu as $group => $items)
                @php $visibleItems = array_filter($items, fn ($item) => ! $item[4] || $isEditor); @endphp
                @if($visibleItems)
                    <div class="mwa-nav__group">{{ $group }}</div>
                    @foreach($visibleItems as [$label, $route, $activeRoutes, $icon])
                        @php $isActive = request()->routeIs(...$activeRoutes); @endphp
                        <a href="{{ route($route) }}" class="mwa-nav__link {{ $isActive ? 'is-active' : '' }}" @if($isActive) aria-current="page" @endif>
                            <i class="bi {{ $icon }}"></i>
                            <span>{{ $label }}</span>
                            @if($route === 'admin.orders.index' && $pendingCount > 0)
                                <span class="mwa-nav__badge" title="Porudžbine na čekanju">{{ $pendingCount }}</span>
                            @endif
                        </a>
                    @endforeach
                @endif
            @endforeach
        </nav>

        <div class="mwa-sidebar__foot">
            <a href="{{ route('index') }}" class="mwa-nav__link" target="_blank" rel="noopener">
                <i class="bi bi-box-arrow-up-right"></i>
                <span>Otvori sajt</span>
            </a>
        </div>
    </aside>
    <div class="mwa-overlay" data-mwa-sidebar-close></div>

    {{-- ================= SADRŽAJ ================= --}}
    <div class="mwa-main">

        <header class="mwa-header">
            <button type="button" class="mwa-header__menu" id="mwaSidebarToggle" aria-label="Otvori meni" aria-controls="mwaSidebar">
                <i class="bi bi-list"></i>
            </button>

            <h1 class="mwa-header__title">@yield('header-title', 'Admin')</h1>

            <div class="mwa-header__right">
                {{-- Lokal: editor bira, admin vidi svoj --}}
                @if($isEditor)
                    <form method="POST" action="{{ route('admin.switchRestaurant') }}" class="mwa-restaurant-switch">
                        @csrf
                        <i class="bi bi-geo-alt"></i>
                        <select name="restaurant_id" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Izbor lokala">
                            @if(! $adminRestaurant)
                                <option value="">Izaberite lokal</option>
                            @endif
                            @foreach(\App\Models\Restaurant::orderBy('id')->get() as $restaurantOption)
                                <option value="{{ $restaurantOption->id }}" @selected($adminRestaurant?->id === $restaurantOption->id)>
                                    {{ $restaurantOption->name }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                @elseif($adminRestaurant)
                    <span class="mwa-chip"><i class="bi bi-geo-alt"></i> {{ $adminRestaurant->name }}</span>
                @endif

                @if($adminRestaurant)
                    <span class="mwa-status {{ $adminRestaurantOpen ? 'is-open' : 'is-closed' }}" title="Da li lokal trenutno prima porudžbine">
                        <span class="mwa-status__dot"></span>
                        {{ $adminRestaurantOpen ? 'Prima porudžbine' : 'Zatvoreno' }}
                    </span>
                @endif

                {{-- Push obaveštenja o novim porudžbinama (prikazuje se samo ako browser podržava i VAPID ključ je podešen) --}}
                @if(config('services.firebase.vapid_key'))
                    <button type="button" class="mwa-push-btn" id="mwaPushButton" hidden
                            data-token-url="{{ route('admin.fcm.token') }}"
                            data-vapid-key="{{ config('services.firebase.vapid_key') }}"
                            data-firebase='@json(config('services.firebase.web'))'>
                        <i class="bi bi-bell"></i>
                        <span data-push-label>Uključi obaveštenja</span>
                    </button>
                @endif

                <div class="dropdown">
                    <button class="mwa-user" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="mwa-user__avatar">{{ mb_strtoupper(mb_substr($adminUser->name ?? 'A', 0, 1)) }}</span>
                        <span class="mwa-user__name">{{ $adminUser->name ?? '' }}</span>
                        <i class="bi bi-chevron-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow">
                        <li class="dropdown-item-text small text-muted">{{ $adminUser->email ?? '' }}</li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="{{ route('admin.account.password') }}"><i class="bi bi-key me-2"></i>Promena lozinke</a></li>
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="dropdown-item"><i class="bi bi-box-arrow-right me-2"></i>Odjava</button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="mwa-content">
            @if(session('success'))
                <div class="mwa-alert mwa-alert--success" role="status">
                    <i class="bi bi-check-circle-fill"></i> <span>{{ session('success') }}</span>
                </div>
            @endif

            @if(session('error'))
                <div class="mwa-alert mwa-alert--error" role="alert">
                    <i class="bi bi-exclamation-circle-fill"></i> <span>{{ session('error') }}</span>
                </div>
            @endif

            @if($errors->any())
                <div class="mwa-alert mwa-alert--error" role="alert">
                    <i class="bi bi-exclamation-circle-fill"></i>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Mobilni meni: otvaranje/zatvaranje sidebar-a
document.addEventListener('DOMContentLoaded', function () {
    const body = document.body;
    const toggle = document.getElementById('mwaSidebarToggle');

    if (toggle) {
        toggle.addEventListener('click', () => body.classList.add('mwa-sidebar-open'));
    }

    document.querySelectorAll('[data-mwa-sidebar-close]').forEach(el => {
        el.addEventListener('click', () => body.classList.remove('mwa-sidebar-open'));
    });

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') body.classList.remove('mwa-sidebar-open');
    });
});
</script>

@if(config('services.firebase.vapid_key'))
    <script type="module" src="{{ asset('js/admin-push.js') }}?v={{ filemtime(public_path('js/admin-push.js')) }}"></script>
@endif

@yield('scripts')
</body>
</html>
