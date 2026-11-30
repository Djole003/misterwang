@php
    /** Cena u formatu "1.290 RSD" */
    $rsd = fn ($value) => number_format((float) $value, 0, ',', '.').' RSD';

    $orderTypeLabels = ['delivery' => 'Dostava', 'takeaway' => 'Preuzimanje'];

    // Podaci za Alpine (modal sa opcijama, pretraga, dodavanje u korpu). Cene su samo procena – konačnu računa server.
    $appConfig = [
        'csrf' => csrf_token(),
        'routes' => [
            'cartAdd' => route('cart.add'),
            'cartData' => route('cart.data'),
            'cartQuantity' => url('/korpa/__INDEX__/kolicina'),
            'cartUpdate' => url('/korpa/__INDEX__'),
            'cartRemove' => url('/korpa/ukloni/__INDEX__'),
            'orderType' => url('/select-order-type'),
            'zoneCheck' => route('delivery.zone.check'),
            'orderSubmit' => route('order.submit'),
        ],
        'orderType' => $orderType,
        'cart' => $cart,
        'maxQuantity' => 50,
        // Checkout u bočnoj korpi
        'restaurantOpen' => $restaurantOpen,
        'orderToken' => (string) \Illuminate\Support\Str::uuid(),
        'customer' => [
            'ime' => auth()->user()->name ?? '',
            'telefon' => auth()->user()->telefon ?? '',
            'adresa' => auth()->user()->adresa ?? '',
        ],
        'largeSurcharge' => (float) config('ordering.large_portion_surcharge'),
        'largePortionValue' => config('ordering.large_portion_value', 'velika'),
        'sauces' => config('ordering.sauces', []),
        'meats' => config('ordering.meats', []),
        'spiceLevels' => config('ordering.spice_levels', []),
        'spiceSauces' => config('ordering.spice_required_sauces', []),
        'cartCount' => $cartCount,
        'cartTotal' => $cartTotal,
        'products' => $categories->flatMap(fn ($category) => $category['products'])->keyBy('id'),
        'categories' => $categories->map(fn ($category) => [
            'slug' => $category['slug'],
            'products' => collect($category['products'])->map(fn ($product) => [
                'id' => $product['id'],
                'search' => mb_strtolower($product['name'].' '.$product['description']),
            ])->values(),
        ])->values(),
    ];
@endphp
<!DOCTYPE html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Mister Wang – Poručite online{{ $restaurant ? ' | '.$restaurant->name : '' }}</title>
    <meta name="description" content="Mister Wang – kineski restoran u Beogradu. Ceo jelovnik na jednom mestu, poručite dostavu ili preuzimanje.">

    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#1c1c1e">
    <link rel="icon" type="image/png" href="{{ asset('assets/logo.png') }}">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="{{ asset('css/order-app.css') }}?v={{ filemtime(public_path('css/order-app.css')) }}" rel="stylesheet">
</head>

<body class="mw-body" x-data="orderApp(@js($appConfig))">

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

{{-- ================= HEADER ================= --}}
@include('partials.site-header')

@if(! $restaurant)
    {{-- ================= IZBOR LOKALA ================= --}}
    <section class="container mw-choose">
        <h1 class="mw-section-title">Izaberite lokal</h1>
        <p class="text-muted">Cene i ponuda zavise od lokala iz kog poručujete.</p>
        <div class="row g-3">
            @foreach($restaurants as $item)
                <div class="col-12 col-sm-6 col-lg-3">
                    <form method="POST" action="{{ route('select.restaurant.store') }}" class="h-100">
                        @csrf
                        <input type="hidden" name="restaurant_id" value="{{ $item->id }}">
                        <button type="submit" class="mw-choose__card">
                            @if($item->image_path)
                                <img src="{{ asset($item->image_path) }}" alt="" loading="lazy">
                            @endif
                            <span class="mw-choose__name">{{ $item->name }}</span>
                            <small class="{{ $item->status['open'] ? 'text-success' : 'text-danger' }}">{{ $item->status['message'] }}</small>
                        </button>
                    </form>
                </div>
            @endforeach
        </div>
    </section>
@else
    {{-- ================= HERO ================= --}}
    <section class="mw-hero" style="--mw-hero-image: url('{{ asset('assets/hero.jpg') }}')">
        <div class="container mw-hero__content">
            <p class="mw-hero__eyebrow"><i class="bi bi-geo-alt"></i> {{ $restaurant->name }} · {{ $orderTypeLabels[$orderType] }}</p>
            <h1 class="mw-hero__title">Mister Wang</h1>
            <p class="mw-hero__text">Autentična kineska kuhinja, sveže pripremljena. Izaberite omiljena jela i poručite za par klikova.</p>
            <a href="#jelovnik" class="btn mw-btn-primary btn-lg">
                Pogledaj jelovnik <i class="bi bi-arrow-down ms-1"></i>
            </a>
        </div>
    </section>

    {{-- ================= JELOVNIK ================= --}}
    <main id="jelovnik" class="mw-menu">

        <div class="mw-menu__toolbar">
            <div class="container">
                <div class="mw-search">
                    <i class="bi bi-search"></i>
                    <input type="search" class="form-control" placeholder="Pretraži jela…" x-model.debounce.150ms="search" aria-label="Pretraga jela">
                </div>

                <nav class="mw-categories" aria-label="Kategorije" x-ref="categoryNav">
                    @foreach($categories as $category)
                        <a href="#kategorija-{{ $category['slug'] }}"
                           class="mw-categories__item"
                           data-category="{{ $category['slug'] }}"
                           :class="{ 'is-active': activeCategory === '{{ $category['slug'] }}' }"
                           x-show="categoryHasMatches('{{ $category['slug'] }}')"
                           @click.prevent="scrollToCategory('{{ $category['slug'] }}')">
                            {{ $category['name'] }}
                        </a>
                    @endforeach
                </nav>
            </div>
        </div>

        <div class="container">
            @forelse($categories as $category)
                <section id="kategorija-{{ $category['slug'] }}"
                         class="mw-category"
                         data-category-section="{{ $category['slug'] }}"
                         x-show="categoryHasMatches('{{ $category['slug'] }}')">
                    <h2 class="mw-category__title">{{ $category['name'] }}</h2>

                    <div class="mw-grid">
                        @foreach($category['products'] as $product)
                            <article class="mw-card" x-show="productMatches({{ $product['id'] }})" data-product-id="{{ $product['id'] }}">
                                <div class="mw-card__media">
                                    @if($product['image_url'])
                                        <img src="{{ $product['image_url'] }}" alt="{{ $product['name'] }}" loading="lazy">
                                    @endif
                                    @if($product['discount_percent'] > 0 && $product['base_price'] > $product['price'])
                                        <span class="mw-card__badge">-{{ $product['discount_percent'] }}%</span>
                                    @endif
                                </div>

                                <div class="mw-card__body">
                                    <h3 class="mw-card__name">{{ $product['name'] }}</h3>
                                    @if($product['description'] !== '')
                                        <p class="mw-card__desc">{{ $product['description'] }}</p>
                                    @endif

                                    <div class="mw-card__footer">
                                        <div class="mw-card__prices">
                                            <span class="mw-price">{{ $rsd($product['price']) }}</span>
                                            @if($product['base_price'] > $product['price'])
                                                <span class="mw-price-old">{{ $rsd($product['base_price']) }}</span>
                                            @endif
                                            <span class="mw-price-other">{{ $orderTypeLabels[$product['other_order_type']] }}: {{ $rsd($product['other_price']) }}</span>
                                        </div>

                                        <button type="button"
                                                class="mw-add-btn"
                                                :disabled="addingProductId === {{ $product['id'] }}"
                                                @click="{{ $product['needs_options'] ? 'openProduct' : 'quickAdd' }}({{ $product['id'] }})"
                                                aria-label="Dodaj {{ $product['name'] }} u korpu">
                                            <i class="bi bi-plus-lg"></i>
                                            <span>{{ $product['needs_options'] ? 'Izaberi' : 'Dodaj' }}</span>
                                        </button>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @empty
                <p class="mw-empty">Ovaj lokal trenutno nema dostupnih proizvoda.</p>
            @endforelse

            <p class="mw-empty" x-show="search.trim() !== '' && !anyMatches()" x-cloak>
                Nema jela za „<span x-text="search"></span>”.
            </p>
        </div>
    </main>
@endif

{{-- ================= MODAL ZA JELO ================= --}}
{{-- Na telefonu preko celog ekrana; sadržaj se skroluje, a donji deo (količina, cena, dugme) ostaje fiksiran --}}
<div class="modal fade" id="productModal" tabindex="-1" aria-hidden="true" aria-labelledby="mwProductTitle" x-ref="productModal">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down mw-pm-dialog">
        <form class="modal-content mw-pm" novalidate @submit.prevent="submitProduct()">
            <template x-if="product">
                <div class="d-contents">
                    <div class="modal-body mw-pm__body" x-ref="productBody">
                        <div class="mw-pm__hero">
                            <img :src="product.image_url" :alt="product.name" x-show="product.image_url">
                            <button type="button" class="mw-pm__close" data-bs-dismiss="modal" aria-label="Zatvori">
                                <i class="bi bi-x-lg"></i>
                            </button>
                            <span class="mw-pm__badge" x-show="product.base_price > product.price" x-text="'-' + product.discount_percent + '%'"></span>
                        </div>

                        <div class="mw-pm__intro">
                            <h2 class="mw-pm__title" id="mwProductTitle" x-text="product.name"></h2>
                            <p class="mw-pm__desc" x-show="product.description" x-text="product.description"></p>
                            <div class="mw-pm__price">
                                <span class="mw-price" x-text="formatPrice(product.price)"></span>
                                <span class="mw-price-old" x-show="product.base_price > product.price" x-text="formatPrice(product.base_price)"></span>
                                <span class="mw-pm__price-note">cena porcije</span>
                            </div>
                        </div>

                        {{-- Veličina --}}
                        <section class="mw-pm__group" x-show="product.has_size" :class="{ 'is-missing': showMissing && !options.size }" data-group="size">
                            <header class="mw-pm__group-head">
                                <h3>Veličina</h3>
                                <span class="mw-pm__tag" :class="options.size ? 'is-done' : 'is-required'"
                                      x-text="options.size ? '✓ ' + (options.size === config.largePortionValue ? 'Velika' : 'Mala') : 'Obavezno'"></span>
                            </header>
                            <div class="mw-chips">
                                <label class="mw-chip">
                                    <input type="radio" name="mw_size" value="mala" x-model="options.size">
                                    <span>Mala</span>
                                </label>
                                <label class="mw-chip">
                                    <input type="radio" name="mw_size" :value="config.largePortionValue" x-model="options.size">
                                    <span>Velika <small x-text="'+' + formatPrice(config.largeSurcharge)"></small></span>
                                </label>
                            </div>
                        </section>

                        {{-- Sos --}}
                        <section class="mw-pm__group" x-show="product.has_sos" :class="{ 'is-missing': showMissing && !options.sos }" data-group="sos">
                            <header class="mw-pm__group-head">
                                <h3>Sos</h3>
                                <span class="mw-pm__tag" :class="options.sos ? 'is-done' : 'is-required'" x-text="options.sos ? '✓ ' + options.sos : 'Obavezno'"></span>
                            </header>
                            <div class="mw-chips">
                                <template x-for="sauce in config.sauces" :key="sauce">
                                    <label class="mw-chip">
                                        <input type="radio" name="mw_sos" :value="sauce" x-model="options.sos">
                                        <span x-text="sauce"></span>
                                    </label>
                                </template>
                            </div>
                        </section>

                        {{-- Meso --}}
                        <section class="mw-pm__group" x-show="product.has_meat" :class="{ 'is-missing': showMissing && !options.meat }" data-group="meat">
                            <header class="mw-pm__group-head">
                                <h3>Meso</h3>
                                <span class="mw-pm__tag" :class="options.meat ? 'is-done' : 'is-required'" x-text="options.meat ? '✓ ' + options.meat : 'Obavezno'"></span>
                            </header>
                            <div class="mw-chips">
                                <template x-for="meat in config.meats" :key="meat">
                                    <label class="mw-chip">
                                        <input type="radio" name="mw_meat" :value="meat" x-model="options.meat">
                                        <span x-text="meat"></span>
                                    </label>
                                </template>
                            </div>
                        </section>

                        {{-- Ljutina (sečuan jela i sečuan sos) --}}
                        <section class="mw-pm__group" x-show="needsSpice()" :class="{ 'is-missing': showMissing && needsSpice() && !options.spice }" data-group="spice">
                            <header class="mw-pm__group-head">
                                <h3>Ljutina</h3>
                                <span class="mw-pm__tag" :class="options.spice ? 'is-done' : 'is-required'" x-text="options.spice ? '✓ ' + options.spice : 'Obavezno'"></span>
                            </header>
                            <div class="mw-chips" role="radiogroup" aria-label="Ljutina">
                                <template x-for="level in config.spiceLevels" :key="level">
                                    <label class="mw-chip">
                                        <input type="radio" name="mw_spice" :value="level" x-model="options.spice">
                                        <span x-text="'🌶️ ' + level"></span>
                                    </label>
                                </template>
                            </div>
                        </section>

                        {{-- Pirinač --}}
                        <section class="mw-pm__group" x-show="product.has_rice">
                            <header class="mw-pm__group-head">
                                <h3>Mešanje pirinča</h3>
                                <span class="mw-pm__tag" :class="options.mix_rice ? 'is-done' : ''" x-text="options.mix_rice ? (options.mix_rice === 'da' ? '✓ Meša se' : '✓ Ne meša se') : 'Opciono'"></span>
                            </header>
                            <div class="mw-chips">
                                <label class="mw-chip"><input type="radio" name="mw_rice" value="da" x-model="options.mix_rice"><span>Da, umešaj</span></label>
                                <label class="mw-chip"><input type="radio" name="mw_rice" value="ne" x-model="options.mix_rice"><span>Ne, odvojeno</span></label>
                            </div>
                        </section>

                        {{-- Dodaci --}}
                        <section class="mw-pm__group" x-show="product.addons.length > 0">
                            <header class="mw-pm__group-head">
                                <h3>Dodaci</h3>
                                <span class="mw-pm__tag" :class="options.addons.length ? 'is-done' : ''"
                                      x-text="options.addons.length ? '✓ Izabrano: ' + options.addons.length : 'Opciono'"></span>
                            </header>
                            <div class="mw-addons">
                                <template x-for="addon in product.addons" :key="addon.id">
                                    <label class="mw-addon">
                                        <input type="checkbox" :value="addon.id" x-model.number="options.addons">
                                        <span class="mw-addon__box"><i class="bi bi-check-lg"></i></span>
                                        <span class="mw-addon__name" x-text="addon.name"></span>
                                        <span class="mw-addon__price" x-text="'+' + formatPrice(addon.price)"></span>
                                    </label>
                                </template>
                            </div>
                        </section>

                        {{-- Pribor --}}
                        <section class="mw-pm__group">
                            <header class="mw-pm__group-head">
                                <h3>Pribor</h3>
                                <span class="mw-pm__tag" :class="options.cutlery ? 'is-done' : ''" x-text="options.cutlery ? '✓ ' + cutleryLabel(options.cutlery) : 'Opciono'"></span>
                            </header>
                            <div class="mw-chips">
                                <label class="mw-chip"><input type="radio" name="mw_cutlery" value="stapici" x-model="options.cutlery"><span>🥢 Štapići</span></label>
                                <label class="mw-chip"><input type="radio" name="mw_cutlery" value="plasticni" x-model="options.cutlery"><span>🍴 Plastični</span></label>
                                <label class="mw-chip"><input type="radio" name="mw_cutlery" value="bez" x-model="options.cutlery"><span>Bez pribora</span></label>
                            </div>
                        </section>

                        {{-- Napomena --}}
                        <section class="mw-pm__group mw-pm__group--last">
                            <header class="mw-pm__group-head">
                                <h3><label for="mwNotes" class="m-0">Napomena za kuvara</label></h3>
                                <span class="mw-pm__tag">Opciono</span>
                            </header>
                            <textarea id="mwNotes" class="form-control mw-pm__notes" rows="2" maxlength="255"
                                      x-model="options.notes" placeholder="npr. bez luka, jače ljuto…"></textarea>
                        </section>
                    </div>

                    <div class="modal-footer mw-pm__footer">
                        <p class="mw-pm__error" x-show="error" x-text="error" role="alert"></p>
                        <div class="mw-qty mw-qty--lg">
                            <button type="button" @click="options.quantity = Math.max(1, options.quantity - 1)" :disabled="options.quantity <= 1" aria-label="Smanji količinu">−</button>
                            <span x-text="options.quantity" aria-live="polite"></span>
                            <button type="button" @click="options.quantity = Math.min(config.maxQuantity, options.quantity + 1)" aria-label="Povećaj količinu">+</button>
                        </div>
                        <button type="submit" class="btn mw-btn-primary mw-pm__submit" :disabled="saving">
                            <span><span x-text="editingIndex !== null ? 'Sačuvaj' : 'Dodaj'"></span><span class="mw-pm__submit-extra" x-text="editingIndex !== null ? ' izmene' : ' u korpu'"></span></span>
                            <span class="mw-pm__submit-price" x-text="formatPrice(estimatedTotal())"></span>
                        </button>
                    </div>
                </div>
            </template>
        </form>
    </div>
</div>

{{-- ================= BOČNA KORPA + CHECKOUT ================= --}}
{{-- Koraci: korpa → podaci i pregled porudžbine → potvrda. Sve u istom panelu, bez napuštanja /pocetna. --}}
<div class="offcanvas offcanvas-end mw-drawer" :class="{ 'mw-drawer--wide': step === 'checkout' }"
     tabindex="-1" id="cartDrawer" aria-labelledby="cartDrawerTitle" x-ref="cartDrawer">
    <div class="mw-drawer__head">
        <button type="button" class="mw-drawer__back" x-show="step === 'checkout'" @click="step = 'cart'" aria-label="Nazad na korpu">
            <i class="bi bi-arrow-left"></i>
        </button>
        <div class="flex-grow-1">
            <h2 class="mw-drawer__title" id="cartDrawerTitle"
                x-text="step === 'checkout' ? 'Završetak porudžbine' : (step === 'done' ? 'Porudžbina je primljena' : 'Vaša korpa')">Vaša korpa</h2>
            <p class="mw-drawer__meta">
                @if($restaurant){{ $restaurant->name }} · @endif{{ $orderTypeLabels[$orderType] }}
                <span x-show="step === 'cart' && cart.count > 0" x-text="'· ' + cart.count + (cart.count === 1 ? ' stavka' : ' stavke')"></span>
            </p>
        </div>
        <button type="button" class="mw-drawer__close" data-bs-dismiss="offcanvas" aria-label="Zatvori">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    {{-- ============ KORAK 1: KORPA ============ --}}
    <div class="mw-drawer__body" x-show="step === 'cart'">
        <div class="mw-drawer__empty" x-show="cart.items.length === 0">
            <div class="mw-drawer__empty-icon"><i class="bi bi-bag"></i></div>
            <h3>Korpa je prazna</h3>
            <p>Dodajte omiljena jela sa jelovnika.</p>
            <button type="button" class="btn mw-btn-primary" data-bs-dismiss="offcanvas" @click="goToMenu()">Pogledaj jelovnik</button>
        </div>

        <ul class="mw-cart-list" x-show="cart.items.length > 0">
            <template x-for="item in cart.items" :key="item.index + '-' + item.product_id">
                <li class="mw-cart-item" :class="{ 'is-busy': busyIndex === item.index }">
                    <div class="mw-cart-item__media">
                        <img :src="item.image_url" :alt="item.name" x-show="item.image_url" loading="lazy">
                    </div>

                    <div class="mw-cart-item__info">
                        <div class="mw-cart-item__top">
                            <h3 class="mw-cart-item__name" x-text="item.name"></h3>
                            <button type="button" class="mw-icon-btn" @click="removeItem(item)" :disabled="busyIndex !== null" :aria-label="'Ukloni ' + item.name">
                                <i class="bi bi-trash3"></i>
                            </button>
                        </div>

                        <ul class="mw-cart-item__options" x-show="item.options.length">
                            <template x-for="option in item.options" :key="option">
                                <li x-text="option"></li>
                            </template>
                        </ul>
                        <p class="mw-cart-item__notes" x-show="item.notes" x-text="'„' + item.notes + '”'"></p>

                        <button type="button" class="mw-link-btn" x-show="canEdit(item)" @click="editItem(item)" :disabled="busyIndex !== null">
                            <i class="bi bi-pencil"></i> Izmeni
                        </button>

                        <div class="mw-cart-item__bottom">
                            <div class="mw-qty">
                                <button type="button" @click="changeQuantity(item, -1)" :disabled="busyIndex !== null || item.quantity <= 1" aria-label="Smanji količinu">−</button>
                                <span x-text="item.quantity"></span>
                                <button type="button" @click="changeQuantity(item, 1)" :disabled="busyIndex !== null || item.quantity >= config.maxQuantity" aria-label="Povećaj količinu">+</button>
                            </div>
                            <div class="mw-cart-item__prices">
                                <span class="mw-cart-item__unit" x-text="formatPrice(item.unit_price) + ' / kom'"></span>
                                <strong class="mw-cart-item__total" x-text="formatPrice(item.line_total)"></strong>
                            </div>
                        </div>
                    </div>
                </li>
            </template>
        </ul>
    </div>

    <div class="mw-drawer__foot" x-show="step === 'cart' && cart.items.length > 0">
        <dl class="mw-drawer__sums">
            <div x-show="cart.discount_total > 0">
                <dt>Ušteda (akcija)</dt>
                <dd class="text-success" x-text="'−' + formatPrice(cart.discount_total)"></dd>
            </div>
            <div class="mw-drawer__grand">
                <dt>Ukupno</dt>
                <dd x-text="formatPrice(cart.products_total)"></dd>
            </div>
        </dl>
        <p class="mw-drawer__note">
            @if($orderType === 'delivery')
                <i class="bi bi-scooter"></i> Cena dostave se računa u sledećem koraku, posle provere adrese.
            @else
                <i class="bi bi-bag"></i> Preuzimanje u lokalu{{ $restaurant ? ' '.$restaurant->name : '' }} – bez troška dostave.
            @endif
        </p>
        <div class="mw-drawer__actions">
            <button type="button" class="btn mw-btn-outline" data-bs-dismiss="offcanvas">Nastavi poručivanje</button>
            <a href="{{ route('order.checkout') }}" class="btn mw-btn-primary" @click.prevent="goToCheckout()">
                Na plaćanje <i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>
    </div>

    {{-- ============ KORAK 2: PODACI I PREGLED ============ --}}
    <form class="mw-drawer__body mw-co" x-show="step === 'checkout'" x-cloak novalidate id="spaCheckoutForm" @submit.prevent="submitOrder()">

        <div class="mw-alert mw-alert--error" x-show="generalError" role="alert">
            <i class="bi bi-exclamation-circle-fill"></i>
            <div x-text="generalError"></div>
        </div>

        <div class="mw-alert mw-alert--error" x-show="!config.restaurantOpen" role="alert">
            <i class="bi bi-clock-history"></i>
            <div>Lokal trenutno ne radi – porudžbina ne može da se pošalje dok se ne otvori.</div>
        </div>

        <section class="mw-co__section">
            <h3 class="mw-co__title"><span class="mw-panel__step">1</span> Kontakt podaci</h3>

            <label class="mw-label" for="coName">Ime i prezime <span class="mw-req">*</span></label>
            <input id="coName" type="text" class="form-control mw-input" :class="{ 'is-invalid': fieldError('ime') }"
                   x-model="form.ime" autocomplete="name" maxlength="100" placeholder="npr. Marko Marković">
            <div class="invalid-feedback" x-text="fieldError('ime')"></div>

            @if($orderType === 'delivery')
                <label class="mw-label mt-3" for="coPhone">Broj telefona <span class="mw-req">*</span></label>
                <input id="coPhone" type="tel" class="form-control mw-input" :class="{ 'is-invalid': fieldError('telefon') }"
                       x-model="form.telefon" autocomplete="tel" maxlength="30" placeholder="06x xxx xxxx">
                <div class="invalid-feedback" x-text="fieldError('telefon')"></div>
            @endif
        </section>

        @if($orderType === 'delivery')
            <section class="mw-co__section">
                <h3 class="mw-co__title"><span class="mw-panel__step">2</span> Adresa dostave</h3>

                <label class="mw-label" for="coAddress">Ulica i broj <span class="mw-req">*</span></label>
                <div class="mw-address">
                    <input id="coAddress" type="text" class="form-control mw-input"
                           :class="{ 'is-invalid': fieldError('adresa') || zone.status === 'error' }"
                           x-model="form.adresa" @input="onAddressInput()" autocomplete="street-address" maxlength="255"
                           placeholder="npr. Požeška 83, stan 5">
                    <button type="button" class="btn mw-btn-outline" @click="checkZone(true)" :disabled="zone.status === 'checking'">
                        <span x-show="zone.status !== 'checking'"><i class="bi bi-geo-alt"></i> Proveri</span>
                        <span x-show="zone.status === 'checking'" class="spinner-border spinner-border-sm" role="status" aria-label="Provera adrese"></span>
                    </button>
                </div>
                <div class="mw-field-error" x-show="fieldError('adresa')" x-text="fieldError('adresa')"></div>

                <div class="mw-zone" x-show="zone.status === 'ok'" aria-live="polite">
                    <div class="mw-zone__row"><span><i class="bi bi-check-circle-fill"></i> Dostavljamo u zonu <strong x-text="zone.name"></strong></span></div>
                    <div class="mw-zone__facts">
                        <span>Dostava: <strong x-text="formatPrice(zone.price)"></strong></span>
                        <span>Minimum: <strong x-text="formatPrice(zone.minimum)"></strong></span>
                    </div>
                    <div class="mw-zone__warning" x-show="belowMinimum()"
                         x-text="'Za ovu zonu dodajte još ' + formatPrice(zone.minimum - cart.products_total) + ' proizvoda do minimalnog iznosa.'"></div>
                </div>
                <div class="mw-alert mw-alert--error mw-alert--inline" x-show="zone.status === 'error'" x-text="zone.message" role="alert"></div>
                <p class="mw-hint" x-show="zone.status === 'idle'">Adresu proveravamo automatski dok kucate.</p>
                <div class="mw-alert mw-alert--error mw-alert--inline" x-show="fieldError('minimum')" x-text="fieldError('minimum')"></div>
            </section>
        @endif

        <section class="mw-co__section">
            <h3 class="mw-co__title"><span class="mw-panel__step">{{ $orderType === 'delivery' ? 3 : 2 }}</span> Napomena <small>(opciono)</small></h3>
            <textarea class="form-control mw-input" rows="2" maxlength="500" x-model="form.napomena"
                      :class="{ 'is-invalid': fieldError('napomena') }" placeholder="npr. zvono ne radi, pozovite kad stignete"></textarea>
            <div class="invalid-feedback" x-text="fieldError('napomena')"></div>
        </section>

        <section class="mw-co__section">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h3 class="mw-co__title mb-0">Pregled porudžbine</h3>
                <button type="button" class="mw-link-btn" @click="step = 'cart'">Izmeni</button>
            </div>
            <ul class="mw-co__items">
                <template x-for="item in cart.items" :key="'co-' + item.index">
                    <li>
                        <div>
                            <span class="mw-co__qty" x-text="item.quantity + '×'"></span>
                            <span class="fw-semibold" x-text="item.name"></span>
                            <div class="mw-co__opts" x-show="item.options.length" x-text="item.options.join(' · ')"></div>
                            <div class="mw-co__opts fst-italic" x-show="item.notes" x-text="'„' + item.notes + '”'"></div>
                        </div>
                        <span class="fw-semibold text-nowrap" x-text="formatPrice(item.line_total)"></span>
                    </li>
                </template>
            </ul>
        </section>
    </form>

    <div class="mw-drawer__foot" x-show="step === 'checkout'" x-cloak>
        <dl class="mw-drawer__sums">
            <div>
                <dt>Proizvodi</dt>
                <dd x-text="formatPrice(cart.products_total)"></dd>
            </div>
            <div x-show="cart.discount_total > 0">
                <dt>Ušteda (akcija)</dt>
                <dd class="text-success" x-text="'−' + formatPrice(cart.discount_total)"></dd>
            </div>
            @if($orderType === 'delivery')
                <div>
                    <dt>Dostava</dt>
                    <dd x-text="zone.status === 'ok' ? formatPrice(zone.price) : 'posle provere adrese'" :class="{ 'text-muted fw-normal': zone.status !== 'ok' }"></dd>
                </div>
            @endif
            <div class="mw-drawer__grand">
                <dt>Ukupno za plaćanje</dt>
                <dd x-text="formatPrice(checkoutTotal())"></dd>
            </div>
        </dl>
        <button type="submit" form="spaCheckoutForm" class="btn mw-btn-primary w-100 mw-co__submit" :disabled="!canSubmitOrder()">
            <span x-show="!submitting">Potvrdi porudžbinu</span>
            <span x-show="submitting"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Šaljemo porudžbinu…</span>
        </button>
        <p class="mw-drawer__note mb-0 mt-2 text-center" x-text="submitHint()"></p>
    </div>

    {{-- ============ KORAK 3: POTVRDA ============ --}}
    <div class="mw-drawer__body mw-done" x-show="step === 'done'" x-cloak>
        <template x-if="placedOrder">
            <div>
                <div class="mw-done__icon"><i class="bi bi-check-lg"></i></div>
                <h3 class="mw-done__title">Hvala<span x-show="placedOrder.name" x-text="', ' + placedOrder.name"></span>!</h3>
                <p class="mw-done__text">
                    Vaša porudžbina <strong x-text="'#' + placedOrder.id"></strong> je primljena.
                    <span x-text="placedOrder.order_type === 'delivery' ? 'Javićemo vam se kada krene ka vama.' : 'Javićemo vam kada bude spremna za preuzimanje.'"></span>
                </p>

                <div class="mw-panel mw-done__card">
                    <ul class="mw-co__items">
                        <template x-for="(item, i) in placedOrder.items" :key="'done-' + i">
                            <li>
                                <span><span class="mw-co__qty" x-text="item.quantity + '×'"></span> <span x-text="item.name"></span></span>
                                <span class="text-nowrap" x-text="formatPrice(item.line_total)"></span>
                            </li>
                        </template>
                    </ul>
                    <dl class="mw-drawer__sums mb-0">
                        <div x-show="placedOrder.order_type === 'delivery'">
                            <dt x-text="'Dostava' + (placedOrder.delivery_zone ? ' (' + placedOrder.delivery_zone + ')' : '')"></dt>
                            <dd x-text="formatPrice(placedOrder.delivery_price)"></dd>
                        </div>
                        <div class="mw-drawer__grand">
                            <dt>Ukupno</dt>
                            <dd x-text="formatPrice(placedOrder.total)"></dd>
                        </div>
                    </dl>
                    <p class="mw-drawer__note mb-0 mt-2" x-show="placedOrder.address" x-text="'Adresa: ' + placedOrder.address"></p>
                </div>

                {{-- Push kupcu: prihvaćena / odbijena porudžbina (prikazuje se samo ako browser podržava) --}}
                <button type="button" class="mw-push-btn mt-3" data-customer-push :data-order-id="placedOrder.id">
                    <i class="bi bi-bell"></i> <span data-push-label>Obaveštavaj me o porudžbini</span>
                </button>

                <div class="d-grid gap-2 mt-3">
                    <button type="button" class="btn mw-btn-primary" data-bs-dismiss="offcanvas" @click="startNewOrder()">Nazad na jelovnik</button>
                    @auth
                        <a href="{{ route('user.orders.index') }}" class="btn mw-btn-outline">Moje narudžbine</a>
                    @endauth
                </div>
            </div>
        </template>
    </div>
</div>

{{-- ================= TOAST ================= --}}
<div class="mw-toast" x-show="toast" x-transition.opacity x-cloak role="status" aria-live="polite">
    <i class="bi bi-check-circle-fill"></i> <span x-text="toast"></span>
    <button type="button" class="mw-toast__action" x-show="toastAction" @click="toast = ''; openCart()">Prikaži korpu</button>
</div>

@include('partials.footer')

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
@include('partials.customer-push')
<script src="{{ asset('js/order-app.js') }}?v={{ filemtime(public_path('js/order-app.js')) }}"></script>
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
<script>
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').then(reg => reg.update()).catch(() => {});
    });
}
</script>
</body>
</html>
