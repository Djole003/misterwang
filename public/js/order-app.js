/*
 * Mister Wang – stranica za poručivanje (Alpine.js komponenta).
 *
 * Cene: sve osnovne vrednosti (snižena cena, doplata za veličinu, cene dodataka) dolaze sa servera
 * (PriceService). JS ih samo sabira za trenutnu procenu u modalu; korpa i porudžbina uvek koriste
 * cene koje server izračuna, a klijent nikad ne šalje cenu.
 */
window.orderApp = function (config) {
    const priceFormatter = new Intl.NumberFormat('sr-RS', { maximumFractionDigits: 0 });

    const CUTLERY_LABELS = { stapici: 'Štapići', plasticni: 'Plastični', bez: 'Bez pribora' };

    const emptyOptions = () => ({
        size: '',
        sos: '',
        meat: '',
        spice: '',
        addons: [],
        mix_rice: '',
        cutlery: '',
        notes: '',
        quantity: 1,
    });

    return {
        config,
        search: '',
        activeCategory: config.categories.length ? config.categories[0].slug : null,

        // Korpa – uvek se zamenjuje podacima sa servera
        cart: config.cart,
        cartCount: config.cart.count,
        cartTotal: config.cart.products_total,
        busyIndex: null,

        // Modal za jelo
        product: null,
        options: emptyOptions(),
        editingIndex: null,
        showMissing: false,
        error: '',
        saving: false,

        // Checkout u bočnoj korpi: 'cart' → 'checkout' → 'done'
        step: 'cart',
        form: {
            ime: config.customer.ime || '',
            telefon: config.customer.telefon || '',
            adresa: config.customer.adresa || '',
            napomena: '',
        },
        zone: { status: 'idle', name: '', price: 0, minimum: 0, message: '' },
        zoneTimer: null,
        lastCheckedAddress: null,
        fieldErrors: {},
        generalError: '',
        submitting: false,
        placedOrder: null,

        toast: '',
        toastAction: false,
        addingProductId: null,
        switchingOrderType: false,
        modal: null,
        drawer: null,
        toastTimer: null,

        init() {
            if (window.bootstrap) {
                if (this.$refs.productModal) {
                    this.modal = new bootstrap.Modal(this.$refs.productModal);
                }
                if (this.$refs.cartDrawer) {
                    this.drawer = new bootstrap.Offcanvas(this.$refs.cartDrawer);
                    // Kad je korpa otvorena, obaveštenje bi prekrivalo dugmad u njenom dnu
                    this.$refs.cartDrawer.addEventListener('show.bs.offcanvas', () => { this.toast = ''; });
                    // Posle potvrde porudžbine sledeće otvaranje počinje od (prazne) korpe
                    this.$refs.cartDrawer.addEventListener('hidden.bs.offcanvas', () => {
                        if (this.step === 'done') {
                            this.step = 'cart';
                            this.placedOrder = null;
                        }
                    });
                }
            }

            // Klik na korpu u header-u drugih stranica vodi na /pocetna#korpa → odmah otvori bočnu korpu
            if (window.location.hash === '#korpa' && this.drawer) {
                history.replaceState(null, '', window.location.pathname + window.location.search);
                this.drawer.show();
            }

            this.observeCategories();
            this.syncStickyOffset();
            window.addEventListener('resize', () => this.syncStickyOffset());
        },

        formatPrice(value) {
            return priceFormatter.format(Math.round(Number(value) || 0)) + ' RSD';
        },

        cutleryLabel(value) {
            return CUTLERY_LABELS[value] || value;
        },

        /** Traka sa kategorijama se lepi tačno ispod header-a (čija visina zavisi od širine ekrana). */
        syncStickyOffset() {
            const header = document.querySelector('.mw-header');
            document.documentElement.style.setProperty('--mw-sticky-top', (header ? header.offsetHeight : 0) + 'px');
        },

        /* ---------- Pretraga ---------- */

        normalizedSearch() {
            return this.search.trim().toLowerCase();
        },

        productMatches(productId) {
            const term = this.normalizedSearch();

            if (term === '') {
                return true;
            }

            for (const category of this.config.categories) {
                const product = category.products.find(item => item.id === productId);
                if (product) {
                    return product.search.includes(term);
                }
            }

            return false;
        },

        categoryHasMatches(slug) {
            const term = this.normalizedSearch();
            const category = this.config.categories.find(item => item.slug === slug);

            if (!category) {
                return false;
            }

            return term === '' || category.products.some(product => product.search.includes(term));
        },

        anyMatches() {
            return this.config.categories.some(category => this.categoryHasMatches(category.slug));
        },

        /* ---------- Kategorije ---------- */

        scrollToCategory(slug) {
            const section = document.getElementById('kategorija-' + slug);

            if (!section) {
                return;
            }

            this.activeCategory = slug;

            const toolbar = document.querySelector('.mw-menu__toolbar');
            const header = document.querySelector('.mw-header');
            const offset = (toolbar ? toolbar.offsetHeight : 0) + (header ? header.offsetHeight : 0) + 8;
            const top = section.getBoundingClientRect().top + window.scrollY - offset;

            window.scrollTo({ top, behavior: 'smooth' });
        },

        goToMenu() {
            const menu = document.getElementById('jelovnik');
            if (menu) {
                menu.scrollIntoView({ behavior: 'smooth' });
            }
        },

        observeCategories() {
            const sections = document.querySelectorAll('[data-category-section]');

            if (!sections.length || !('IntersectionObserver' in window)) {
                return;
            }

            const observer = new IntersectionObserver(entries => {
                const visible = entries
                    .filter(entry => entry.isIntersecting)
                    .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);

                if (visible.length) {
                    this.activeCategory = visible[0].target.dataset.categorySection;
                    this.revealActiveCategoryLink();
                }
            }, { rootMargin: '-35% 0px -55% 0px' });

            sections.forEach(section => observer.observe(section));
        },

        revealActiveCategoryLink() {
            const nav = this.$refs.categoryNav;
            const link = nav ? nav.querySelector(`[data-category="${this.activeCategory}"]`) : null;

            if (nav && link) {
                nav.scrollTo({ left: link.offsetLeft - nav.clientWidth / 2 + link.clientWidth / 2, behavior: 'smooth' });
            }
        },

        /* ---------- Dostava / preuzimanje ---------- */

        async setOrderType(type) {
            if (type === this.config.orderType || this.switchingOrderType) {
                return;
            }

            this.switchingOrderType = true;

            try {
                await fetch(`${this.config.routes.orderType}/${type}`, {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin',
                });
                // Cene jelovnika i korpe zavise od tipa porudžbine → server ponovo renderuje stranicu
                window.location.reload();
            } catch (e) {
                this.switchingOrderType = false;
                this.showToast('Promena nije uspela. Pokušajte ponovo.');
            }
        },

        /* ---------- Modal za jelo ---------- */

        openProduct(productId, prefill = null, editingIndex = null) {
            this.product = this.config.products[productId] || null;
            this.options = { ...emptyOptions(), ...(prefill || {}) };

            // Mešanje pirinča: "Da" je podrazumevano pri dodavanju novog jela (bez doplate)
            if (!prefill && this.product && this.product.has_rice) {
                this.options.mix_rice = 'da';
            }

            this.editingIndex = editingIndex;
            this.showMissing = false;
            this.error = '';

            if (this.product && this.modal) {
                this.modal.show();
                this.$nextTick(() => {
                    if (this.$refs.productBody) {
                        this.$refs.productBody.scrollTop = 0;
                    }
                });
            }
        },

        /** Procena za prikaz – sabira vrednosti koje je izračunao server (PriceService). */
        estimatedTotal() {
            if (!this.product) {
                return 0;
            }

            let unit = Number(this.product.price);

            if (this.product.has_size && this.options.size === this.config.largePortionValue) {
                unit += Number(this.config.largeSurcharge);
            }

            this.product.addons.forEach(addon => {
                if (this.options.addons.includes(addon.id)) {
                    unit += Number(addon.price);
                }
            });

            return unit * this.options.quantity;
        },

        /** Ljutina je obavezna za jelo sa ljutinom (sečuan, peking) ili kada je izabran sečuan sos (server proverava isto). */
        needsSpice() {
            if (!this.product) {
                return false;
            }

            return Boolean(this.product.has_spice)
                || (Boolean(this.product.has_sos) && (this.config.spiceSauces || []).includes(this.options.sos));
        },

        /** Ponuđene vrednosti ljutine za otvoreno jelo ("Neljuto" samo kod jela koja ga nude). */
        spiceLevels() {
            return (this.product && this.product.spice_levels) || this.config.spiceLevels || [];
        },

        missingGroups() {
            const missing = [];

            if (this.product.has_size && !this.options.size) missing.push('size');
            if (this.product.has_sos && !this.options.sos) missing.push('sos');
            if (this.product.has_meat && !this.options.meat) missing.push('meat');
            if (this.needsSpice() && !this.options.spice) missing.push('spice');

            return missing;
        },

        async submitProduct() {
            const missing = this.missingGroups();

            if (missing.length) {
                this.showMissing = true;
                this.error = 'Izaberite obavezne opcije označene crvenom bojom.';

                const first = this.$refs.productModal.querySelector(`[data-group="${missing[0]}"]`);
                if (first) {
                    first.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return;
            }

            this.error = '';
            this.saving = true;

            const wasEditing = this.editingIndex !== null;
            const saved = wasEditing
                ? await this.saveCartItem(this.editingIndex, this.options)
                : await this.addToCart(this.product.id, this.options);

            this.saving = false;

            if (saved && this.modal) {
                this.modal.hide();

                // Posle izmene stavke vraćamo korisnika u korpu
                if (wasEditing && this.drawer) {
                    this.$refs.productModal.addEventListener('hidden.bs.modal', () => this.drawer.show(), { once: true });
                }
            }
        },

        quickAdd(productId) {
            return this.addToCart(productId, { ...emptyOptions() });
        },

        /* ---------- Korpa (postojeći AJAX + JSON rute bočne korpe) ---------- */

        openCart() {
            if (this.drawer) {
                this.drawer.show();
            } else {
                window.location.href = document.querySelector('.mw-cart-btn').getAttribute('href');
            }
        },

        canEdit(item) {
            const product = this.config.products[item.product_id];
            return Boolean(product && product.needs_options);
        },

        editItem(item) {
            const prefill = {
                size: item.details.size || '',
                sos: item.details.sos || '',
                meat: item.details.meat || '',
                spice: item.details.spice || '',
                addons: (item.details.addons || []).map(Number),
                mix_rice: item.details.mix_rice || '',
                cutlery: item.details.cutlery && item.details.cutlery !== 'bez' ? item.details.cutlery : '',
                notes: item.details.notes || '',
                quantity: item.quantity,
            };

            if (this.drawer) {
                this.drawer.hide();
            }

            this.openProduct(item.product_id, prefill, item.index);
        },

        optionsBody(options) {
            const body = new FormData();
            body.append('quantity', options.quantity || 1);

            ['size', 'sos', 'meat', 'spice', 'mix_rice', 'cutlery', 'notes'].forEach(field => {
                if (options[field]) {
                    body.append(field, options[field]);
                }
            });

            (options.addons || []).forEach(addonId => body.append('addons[]', addonId));

            return body;
        },

        async request(method, url, body = null) {
            const headers = {
                'X-CSRF-TOKEN': this.config.csrf,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            };

            // PATCH/PUT/DELETE šaljemo kao POST + _method (Laravel), da bi FormData radio svuda
            if (method !== 'GET' && method !== 'POST') {
                body = body || new FormData();
                body.append('_method', method);
                method = 'POST';
            }

            const response = await fetch(url, { method, headers, credentials: 'same-origin', body });
            const data = await response.json().catch(() => ({}));

            return { ok: response.ok && data.success !== false, data };
        },

        applyCart(data) {
            if (!data || !data.cart) {
                return;
            }

            this.cart = data.cart;
            this.cartCount = data.cart.count;
            this.cartTotal = data.cart.products_total;
        },

        itemUrl(template, index) {
            return template.replace('__INDEX__', index);
        },

        async addToCart(productId, options) {
            this.addingProductId = productId;

            const body = this.optionsBody(options);
            body.append('product_id', productId);

            try {
                const { ok, data } = await this.request('POST', this.config.routes.cartAdd, body);

                if (!ok) {
                    // Poruka sa servera (npr. proizvod trenutno nije dostupan), inače opšta poruka
                    this.error = data.message || 'Dodavanje nije uspelo. Proverite izabrane opcije.';
                    this.showToast(this.error);
                    return false;
                }

                this.applyCart(data);

                const name = this.config.products[productId] ? this.config.products[productId].name : 'Proizvod';
                this.showToast(`${name} je dodat u korpu`, true);

                return true;
            } catch (e) {
                this.showToast('Nema veze sa serverom. Pokušajte ponovo.');
                return false;
            } finally {
                this.addingProductId = null;
            }
        },

        async saveCartItem(index, options) {
            try {
                const { ok, data } = await this.request('PUT', this.itemUrl(this.config.routes.cartUpdate, index), this.optionsBody(options));

                if (!ok) {
                    await this.refreshCart();
                    this.error = data.message || 'Izmena nije sačuvana. Pokušajte ponovo.';
                    return false;
                }

                // Korpa se odmah ponovo otvara sa novim cenama, pa obaveštenje nije potrebno
                this.applyCart(data);

                return true;
            } catch (e) {
                this.showToast('Nema veze sa serverom. Pokušajte ponovo.');
                return false;
            }
        },

        async changeQuantity(item, delta) {
            const quantity = item.quantity + delta;

            if (quantity < 1 || quantity > this.config.maxQuantity || this.busyIndex !== null) {
                return;
            }

            this.busyIndex = item.index;

            try {
                const body = new FormData();
                body.append('quantity', quantity);

                const { ok, data } = await this.request('PATCH', this.itemUrl(this.config.routes.cartQuantity, item.index), body);

                if (ok) {
                    this.applyCart(data);
                } else {
                    await this.refreshCart();
                    this.showToast('Količina nije promenjena. Pokušajte ponovo.');
                }
            } catch (e) {
                this.showToast('Nema veze sa serverom. Pokušajte ponovo.');
            } finally {
                this.busyIndex = null;
            }
        },

        async removeItem(item) {
            if (this.busyIndex !== null) {
                return;
            }

            this.busyIndex = item.index;

            try {
                const { ok, data } = await this.request('DELETE', this.itemUrl(this.config.routes.cartRemove, item.index));

                if (ok) {
                    this.applyCart(data);
                    this.showToast(`${item.name} je uklonjen iz korpe`);
                } else {
                    await this.refreshCart();
                }
            } catch (e) {
                this.showToast('Nema veze sa serverom. Pokušajte ponovo.');
            } finally {
                this.busyIndex = null;
            }
        },

        /* ---------- Checkout u bočnoj korpi ---------- */

        goToCheckout() {
            if (!this.cart.items.length) {
                return;
            }

            this.generalError = '';
            this.fieldErrors = {};
            this.step = 'checkout';

            if (this.config.orderType === 'delivery' && this.form.adresa.trim().length >= 6) {
                this.checkZone(false);
            }
        },

        fieldError(field) {
            return this.fieldErrors[field] ? this.fieldErrors[field][0] : '';
        },

        onAddressInput() {
            clearTimeout(this.zoneTimer);
            delete this.fieldErrors.adresa;

            // Adresa je promenjena → zona mora ponovo da se proveri pre slanja
            if (this.zone.status !== 'checking') {
                this.zone = { status: 'idle', name: '', price: 0, minimum: 0, message: '' };
            }

            // Ne na svaki taster: 800ms posle poslednjeg kucanja
            this.zoneTimer = setTimeout(() => this.checkZone(false), 800);
        },

        /** Postojeća provera zone (POST /check-delivery-zone – GeocodingService + keš + rate limit). */
        async checkZone(force) {
            const address = this.form.adresa.trim();

            if (address.length < 6) {
                if (force) {
                    this.zone = { status: 'error', name: '', price: 0, minimum: 0, message: 'Unesite punu adresu (ulica i broj).' };
                }
                return;
            }

            if (this.zone.status === 'checking' || (!force && address === this.lastCheckedAddress && this.zone.status !== 'idle')) {
                return;
            }

            this.lastCheckedAddress = address;
            this.zone = { ...this.zone, status: 'checking' };

            try {
                const response = await fetch(this.config.routes.zoneCheck, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.config.csrf,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ address }),
                });
                const data = await response.json().catch(() => ({}));

                // Odgovor za staru adresu (korisnik je u međuvremenu kucao) – proveri novu
                if (this.form.adresa.trim() !== address) {
                    this.zone = { status: 'idle', name: '', price: 0, minimum: 0, message: '' };
                    this.onAddressInput();
                    return;
                }

                this.zone = data.success
                    ? { status: 'ok', name: data.zone, price: Number(data.price), minimum: Number(data.minimum), message: '' }
                    : { status: 'error', name: '', price: 0, minimum: 0, message: data.message || 'Ne vršimo dostavu na ovu adresu.' };

                if (!data.success) {
                    this.lastCheckedAddress = response.status === 429 ? null : address;
                }
            } catch (e) {
                this.lastCheckedAddress = null;
                this.zone = { status: 'error', name: '', price: 0, minimum: 0, message: 'Provera adrese trenutno nije uspela. Pokušajte ponovo.' };
            }
        },

        belowMinimum() {
            return this.zone.status === 'ok' && this.cart.products_total < this.zone.minimum;
        },

        /** Procena za prikaz: proizvodi (server) + dostava za zonu (server). Konačan iznos računa server. */
        checkoutTotal() {
            const delivery = this.config.orderType === 'delivery' && this.zone.status === 'ok' ? this.zone.price : 0;
            return Number(this.cart.products_total) + Number(delivery);
        },

        canSubmitOrder() {
            if (this.submitting || !this.cart.items.length || !this.config.restaurantOpen) {
                return false;
            }

            if (this.config.orderType === 'delivery') {
                return this.zone.status === 'ok' && !this.belowMinimum();
            }

            return true;
        },

        submitHint() {
            if (!this.config.restaurantOpen) {
                return 'Lokal trenutno ne radi.';
            }
            if (this.config.orderType === 'delivery' && this.zone.status !== 'ok') {
                return 'Dugme postaje aktivno kada potvrdimo da dostavljamo na vašu adresu.';
            }
            if (this.belowMinimum()) {
                return 'Iznos je ispod minimuma za vašu zonu.';
            }
            return 'Proverite podatke i stavke pre potvrde.';
        },

        async submitOrder() {
            if (!this.canSubmitOrder()) {
                return;
            }

            this.submitting = true;
            this.generalError = '';
            this.fieldErrors = {};

            const body = new FormData();
            body.append('order_token', this.config.orderToken);
            body.append('ime', this.form.ime.trim());
            body.append('napomena', this.form.napomena.trim());

            if (this.config.orderType === 'delivery') {
                body.append('telefon', this.form.telefon.trim());
                body.append('adresa', this.form.adresa.trim());
            }

            try {
                const { ok, data } = await this.request('POST', this.config.routes.orderSubmit, body);

                if (!ok) {
                    // Korpa i uneti podaci ostaju – greške se prikazuju uz polja
                    const errors = data.errors || {};
                    this.fieldErrors = errors;

                    const general = [].concat(errors.cart || [], errors.restaurant || []);
                    this.generalError = general.length
                        ? general.join(' ')
                        : (Object.keys(errors).length ? 'Proverite označena polja.' : (data.message || 'Porudžbina nije poslata. Pokušajte ponovo.'));

                    await this.refreshCart();
                    return;
                }

                this.placedOrder = data.order;
                this.applyCart(data);
                this.step = 'done';
            } catch (e) {
                this.generalError = 'Nema veze sa serverom. Proverite internet i pokušajte ponovo.';
            } finally {
                this.submitting = false;
            }
        },

        startNewOrder() {
            this.goToMenu();
        },

        /** Ponovo učitava korpu sa servera (npr. ako je korpa izmenjena u drugom tabu). */
        async refreshCart() {
            try {
                const { data } = await this.request('GET', this.config.routes.cartData);
                this.applyCart(data);
            } catch (e) {
                // ostaje poslednje poznato stanje
            }
        },

        showToast(message, withCartAction = false) {
            this.toast = message;
            this.toastAction = withCartAction;
            clearTimeout(this.toastTimer);
            this.toastTimer = setTimeout(() => { this.toast = ''; }, 3000);
        },
    };
};
