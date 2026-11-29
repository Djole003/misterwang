{{--
    Zajednički header javnog sajta (/pocetna, Moje narudžbine, Moj profil).
    Očekuje: $restaurant, $restaurants (sa ->status), $orderType, $cartCount, $cartTotal.
    Alpine: roditelj daje setOrderType(), switchingOrderType, openCart(), cartCount, cartTotal i formatPrice()
    (na /pocetna orderApp iz order-app.js, na ostalim stranicama siteHeader iz site-header.js).
--}}
@php
    $rsd ??= fn ($value) => number_format((float) $value, 0, ',', '.').' RSD';
    $orderTypeLabels ??= ['delivery' => 'Dostava', 'takeaway' => 'Preuzimanje'];
@endphp
<header class="mw-header">
    <div class="container mw-header__inner">

        <a href="{{ route('index') }}" class="mw-brand" aria-label="Mister Wang – početna">
            <img src="{{ asset('assets/logo.png') }}" alt="" class="mw-brand__logo">
            <span class="mw-brand__name">Mister Wang</span>
        </a>

        <div class="mw-header__controls">

            {{-- Izbor lokala --}}
            <div class="dropdown">
                <button class="mw-pill dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-geo-alt-fill"></i>
                    <span class="mw-pill__text">{{ $restaurant?->name ?? 'Izaberite lokal' }}</span>
                </button>
                <ul class="dropdown-menu shadow mw-restaurant-menu">
                    @foreach($restaurants as $item)
                        <li>
                            <form method="POST" action="{{ route('select.restaurant.store') }}">
                                @csrf
                                <input type="hidden" name="restaurant_id" value="{{ $item->id }}">
                                <button type="submit" class="dropdown-item d-flex justify-content-between align-items-center gap-3 {{ $restaurant?->id === $item->id ? 'active' : '' }}">
                                    <span>{{ $item->name }}</span>
                                    <small class="{{ $item->status['open'] ? 'text-success' : 'text-danger' }}">{{ $item->status['message'] }}</small>
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- Dostava / preuzimanje --}}
            <div class="mw-toggle" role="group" aria-label="Način preuzimanja">
                @foreach($orderTypeLabels as $type => $label)
                    <button type="button"
                            class="mw-toggle__btn {{ $orderType === $type ? 'is-active' : '' }}"
                            :disabled="switchingOrderType"
                            @click="setOrderType('{{ $type }}')"
                            aria-pressed="{{ $orderType === $type ? 'true' : 'false' }}">
                        <i class="bi {{ $type === 'delivery' ? 'bi-scooter' : 'bi-bag' }}"></i>
                        <span>{{ $label }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        <div class="mw-header__actions">
            @auth
                @if(in_array(auth()->user()->role, ['admin', 'editor'], true))
                    <a href="{{ route('admin.dashboard') }}" class="mw-icon-link" title="Admin panel"><i class="bi bi-speedometer2"></i></a>
                @endif
                <a href="{{ route('user.orders.index') }}" class="mw-icon-link" title="Moje narudžbine"><i class="bi bi-person-circle"></i></a>
            @else
                <a href="{{ route('login') }}" class="mw-icon-link" title="Prijava"><i class="bi bi-person"></i></a>
            @endauth

            {{-- Korpa: otvara bočnu korpu (bez JS-a vodi na postojeću stranicu korpe) --}}
            <a href="{{ route('order.cart') }}" class="mw-cart-btn" aria-label="Otvori korpu"
               aria-controls="cartDrawer" @click.prevent="openCart()">
                <i class="bi bi-bag-fill"></i>
                <span class="mw-cart-btn__count" x-text="cartCount" x-show="cartCount > 0">{{ $cartCount }}</span>
                <span class="mw-cart-btn__total" x-text="formatPrice(cartTotal)">{{ $rsd($cartTotal) }}</span>
            </a>
        </div>
    </div>
</header>
