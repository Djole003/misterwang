<?php

/*
|--------------------------------------------------------------------------
| Pravila poručivanja i cena
|--------------------------------------------------------------------------
|
| Jedno mesto za sve vrednosti koje utiču na cenu porudžbine.
| Sve cene računa App\Services\PriceService – view-ovi i JavaScript
| samo prikazuju (procenjuju) vrednosti koje dobiju odavde.
|
*/

return [

    /*
    | Akcijski popust u procentima koji se primenjuje na osnovnu cenu
    | proizvoda (lokalna cena lokala ili opšta cena proizvoda).
    | Cena se zaokružuje na ceo dinar POSLE primene popusta.
    */
    'discount_percent' => 15,

    /*
    | Slug-ovi kategorija na koje se popust NE primenjuje (npr. piće).
    */
    'discount_excluded_category_slugs' => ['pice'],

    /*
    | Doplata u dinarima za veliku porciju (details.size === 'velika').
    | Dodaje se na cenu posle popusta i ne umanjuje se popustom.
    */
    'large_portion_surcharge' => 200,

    /*
    | Vrednost polja "size" koja označava veliku porciju.
    */
    'large_portion_value' => 'velika',

    /*
    | Ponuđeni sosevi u modalu "Dodaj u korpu" (vrednost se čuva u details.sos).
    | Sosevi nemaju doplatu.
    */
    'sauces' => ['Tomato', 'Soja', 'Sečuan'],

    /*
    | Ponuđene vrste mesa u modalu "Dodaj u korpu" (vrednost se čuva u details.meat).
    | Meso nema doplatu.
    */
    'meats' => ['Piletina', 'Svinjetina'],

    /*
    | Ljutina za sečuan jela (vrednost se čuva u details.spice, bez doplate).
    | Izbor je obavezan za proizvode sa products.has_spice_level = true
    | i za svako jelo kome je izabran neki od sledećih soseva.
    */
    'spice_levels' => ['Blago ljuto', 'Srednje ljuto', 'Jako ljuto'],

    /*
    | Dodatna opcija ljutine koja se nudi (na prvom mestu) samo proizvodima sa
    | products.spice_allows_none = true (npr. Peking jela). Sečuan jela je nemaju.
    */
    'spice_level_none' => 'Neljuto',

    'spice_required_sauces' => ['Sečuan'],

    /*
    | Jelovnik na /pocetna: kategorija akcija ide na vrh, odmah ispod nje sekcija
    | "Najprodavanija jela", pa ostale kategorije po redosledu iz admina (categories.sort_order).
    | Najprodavanija jela se traže po nazivu (bez obzira na velika/mala slova i š/č/ć/ž/đ),
    | u ovom redosledu. Proizvodi ostaju i u svojim kategorijama.
    */
    'promotions_category_slug' => 'akcije',

    'bestseller_products' => [
        'Hrskava piletina',
        'Kung Pao piletina',
        'Kraljevska piletina',
        'Meso u sečuan sosu',
        'Meso sa šampinjonima',
    ],

    /*
    | Automatsko otkazivanje porudžbina koje čekaju prihvatanje duže od 60 minuta (orders:close-old).
    | Otkazuju se samo porudžbine nastale OD ovog trenutka (npr. "2026-12-01 10:00"), da stare
    | porudžbine iz vremena pre uvođenja scheduler-a ne bi bile otkazane pri prvom pokretanju.
    | Prazno = automatsko otkazivanje je isključeno (komanda ostaje u scheduler-u, ali ništa ne menja).
    */
    'auto_cancel_orders_from' => env('ORDERS_AUTO_CANCEL_FROM'),

    /*
    | Dostava: kada restoran klikne "Spremno za dostavu", bira vreme dostave (minuti).
    | Posle tog vremena porudžbina automatski prelazi iz "dostavlja_se" u "zavrsena" (orders:finish, svaki minut).
    | Ova vrednost se koristi samo ako vreme nije poslato (npr. stara verzija stranice u browser-u).
    */
    'default_delivery_minutes' => 30,

    'delivery_minutes_options' => [10, 15, 20, 25, 30, 40, 50, 60, 75, 90],

    // Ko naplaćuje dostavu je u bazi (restaurants.charges_delivery) i menja se u adminu → Podešavanja lokala.

    /*
    | Lokal koji se automatski bira kada posetilac otvori sajt bez izabranog lokala.
    | Ako ovaj lokal ne postoji ili nije aktivan, bira se prvi aktivan lokal (po ID-u).
    | Može da se promeni u .env: ORDERING_DEFAULT_RESTAURANT_ID=2
    */
    'default_restaurant_id' => (int) env('ORDERING_DEFAULT_RESTAURANT_ID', 1),

    // Redosled i aktivnost kategorija su u bazi (categories.sort_order / is_active) i uređuju se u adminu.

];
