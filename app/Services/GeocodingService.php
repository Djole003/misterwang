<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Pretvara adresu u koordinate preko Nominatim (OpenStreetMap) servisa.
 *
 * Rezultati se keširaju po normalizovanoj adresi, da se ista adresa ne šalje
 * Nominatimu više puta (provera zone na checkout-u i ponovo pri slanju porudžbine).
 */
class GeocodingService
{
    private const SEARCH_URL = 'https://nominatim.openstreetmap.org/search';

    /** Pronađene adrese se čuvaju 7 dana. */
    private const FOUND_TTL_SECONDS = 7 * 24 * 60 * 60;

    /** Nepronađene adrese se čuvaju kratko (10 min), da korisnik može da ispravi i proba ponovo. */
    private const NOT_FOUND_TTL_SECONDS = 10 * 60;

    private const TIMEOUT_SECONDS = 5;

    /**
     * Koordinate [lat, lng] za adresu u Beogradu, ili null ako adresa nije pronađena / servis nije dostupan.
     *
     * @return array{0: float, 1: float}|null
     */
    public function coordinatesFor(string $address): ?array
    {
        $normalizedAddress = $this->normalize($address);

        if ($normalizedAddress === '') {
            return null;
        }

        $cacheKey = 'geocode:'.sha1($normalizedAddress);
        $cached = Cache::get($cacheKey);

        if (is_array($cached) && array_key_exists('coordinates', $cached)) {
            return $cached['coordinates'];
        }

        $result = $this->lookup($normalizedAddress);

        // null = greška servisa (timeout i sl.) → ne keširamo, sledeći pokušaj ide ponovo
        if ($result === null) {
            return null;
        }

        $coordinates = $result['found'] ? $result['coordinates'] : null;

        Cache::put(
            $cacheKey,
            ['coordinates' => $coordinates],
            $coordinates ? self::FOUND_TTL_SECONDS : self::NOT_FOUND_TTL_SECONDS
        );

        return $coordinates;
    }

    /**
     * Mala slova, bez suvišnih razmaka – "Bulevar  Oslobođenja 10 " i "bulevar oslobođenja 10" su ista adresa.
     */
    public function normalize(string $address): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $address)));
    }

    /**
     * Poziv ka Nominatimu. Vraća null kada servis nije odgovorio ispravno.
     *
     * @return array{found: bool, coordinates: array{0: float, 1: float}|null}|null
     */
    private function lookup(string $normalizedAddress): ?array
    {
        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)
                ->withHeaders([
                    // Nominatim pravila traže User-Agent koji identifikuje aplikaciju
                    'User-Agent' => config('app.name', 'MisterWang').' ordering/1.0 (+'.config('app.url').')',
                    'Accept-Language' => 'sr',
                ])
                ->get(self::SEARCH_URL, [
                    'q' => $normalizedAddress.', Beograd, Srbija',
                    'format' => 'json',
                    'limit' => 1,
                ]);
        } catch (\Throwable $e) {
            Log::warning('Geokodiranje nije uspelo', ['error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('Geokodiranje: neuspešan odgovor', ['status' => $response->status()]);

            return null;
        }

        $first = $response->json('0');

        if (! is_array($first) || ! isset($first['lat'], $first['lon'])) {
            return ['found' => false, 'coordinates' => null];
        }

        return [
            'found' => true,
            'coordinates' => [(float) $first['lat'], (float) $first['lon']],
        ];
    }
}
