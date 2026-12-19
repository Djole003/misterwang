{{--
    Layout javnih stranica naloga (Moje narudžbine, Moj profil) sa istim header-om kao /pocetna.
    Podaci za header (lokal, tip porudžbine, korpa) se računaju isto kao na /pocetna (ProductController@index).
--}}
@php
    $priceService = app(\App\Services\PriceService::class);
    $restaurantStatusService = app(\App\Services\RestaurantStatusService::class);

    $orderType = $priceService->currentOrderType();
    $restaurantId = $priceService->currentRestaurantId();
    $restaurant = $restaurantId ? \App\Models\Restaurant::find($restaurantId) : null;

    $restaurants = \App\Models\Restaurant::where('is_active', true)->orderBy('id')->get()
        ->each(fn ($item) => $item->setAttribute('status', $restaurantStatusService->getStatusMessage($item)));

    $headerCart = app(\App\Services\CartPresenter::class)->present(session('cart', []), $restaurantId, $orderType);
    $cartCount = $headerCart['count'];
    $cartTotal = $headerCart['products_total'];

    $headerConfig = [
        'orderType' => $orderType,
        'orderTypeUrl' => url('/select-order-type'),
        // Korpa se otvara na /pocetna (bočna korpa sa checkout-om postoji samo tamo)
        'cartUrl' => route('index').'#korpa',
        'cartCount' => $cartCount,
        'cartTotal' => $cartTotal,
    ];
@endphp
<!DOCTYPE html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Mister Wang')</title>

    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#1c1c1e">
    <link rel="icon" type="image/png" href="{{ asset('assets/logo.png') }}">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="{{ asset('css/order-app.css') }}?v={{ filemtime(public_path('css/order-app.css')) }}" rel="stylesheet">
</head>

<body class="mw-body" x-data="siteHeader(@js($headerConfig))">

{{-- ================= OBAVEŠTENJA ================= --}}
@if(!empty($openingMessage))
    <div class="mw-banner mw-banner--closed" role="alert">
        <i class="bi bi-clock-history me-1"></i> {{ $openingMessage }}
    </div>
@endif

@if(session('error'))
    <div class="mw-banner mw-banner--closed" role="alert">{{ session('error') }}</div>
@endif

@if(session('success'))
    <div class="mw-banner mw-banner--success" role="status">{{ session('success') }}</div>
@endif

{{-- ================= HEADER (isti kao na /pocetna) ================= --}}
@include('partials.site-header')

<main>
    @yield('content')
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="{{ asset('js/site-header.js') }}?v={{ filemtime(public_path('js/site-header.js')) }}"></script>
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
<script>
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').then(reg => reg.update()).catch(() => {});
    });
}
</script>

@include('partials.customer-push')

@stack('scripts')
</body>
</html>
