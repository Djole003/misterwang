/*
 * Mister Wang – zajednički header javnog sajta na stranicama bez jelovnika (Moje narudžbine, Moj profil).
 * Daje header-u (partials/site-header.blade.php) iste funkcije koje na /pocetna daje orderApp:
 * promena dostave/preuzimanja (postojeća ruta /select-order-type) i dugme korpe sa iznosom.
 */
window.siteHeader = function (config) {
    const priceFormatter = new Intl.NumberFormat('sr-RS', { maximumFractionDigits: 0 });

    return {
        config,
        cartCount: config.cartCount,
        cartTotal: config.cartTotal,
        switchingOrderType: false,

        formatPrice(value) {
            return priceFormatter.format(Math.round(Number(value) || 0)) + ' RSD';
        },

        async setOrderType(type) {
            if (type === this.config.orderType || this.switchingOrderType) {
                return;
            }

            this.switchingOrderType = true;

            try {
                await fetch(`${this.config.orderTypeUrl}/${type}`, {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin',
                });
                // Iznos korpe zavisi od tipa porudžbine → server ponovo renderuje stranicu
                window.location.reload();
            } catch (e) {
                this.switchingOrderType = false;
            }
        },

        /** Bočna korpa sa checkout-om je na /pocetna – otvara se odmah po učitavanju (#korpa). */
        openCart() {
            window.location.href = this.config.cartUrl;
        },
    };
};
