<?php

namespace App\Services;

use App\Models\RadnoVreme;
use App\Models\Restaurant;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Jedini izvor istine za to da li lokal radi.
 *
 * Radno vreme za dan "dan" važi od otvara_se do zatvara_se. Ako je zatvara_se
 * manje ili jednako otvara_se (npr. 18:00 – 02:00), lokal se zatvara sledećeg dana,
 * pa vreme posle ponoći pripada radnom vremenu prethodnog dana.
 */
class RestaurantStatusService
{
    public function isRestaurantOpen(Restaurant $restaurant, ?CarbonInterface $at = null): bool
    {
        // Ako je restoran označen kao neaktivan
        if (! $restaurant->is_active) {
            return false;
        }

        // Admin je ručno zatvorio lokal (dugme na dashboard-u) – važi bez obzira na radno vreme
        if ($this->isManuallyClosed($restaurant)) {
            return false;
        }

        $now = $this->now($at);

        // Danas otvoreno, ili još traje jučerašnje radno vreme koje prelazi ponoć
        foreach ([$now->copy()->startOfDay(), $now->copy()->subDay()->startOfDay()] as $day) {
            $window = $this->openingWindow($restaurant, $day);

            if ($window && $now->greaterThanOrEqualTo($window['opens']) && $now->lessThan($window['closes'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ručno zatvaranje lokala iz admin panela (tabela restaurant_status, jedan red po lokalu).
     * Lokal bez reda u tabeli nije ručno zatvoren.
     */
    public function isManuallyClosed(Restaurant $restaurant): bool
    {
        $isOpen = DB::table('restaurant_status')
            ->where('restaurant_id', $restaurant->id)
            ->value('is_open');

        return $isOpen !== null && ! (bool) $isOpen;
    }

    /**
     * Ručno otvara/zatvara samo zadati lokal.
     */
    public function setManuallyOpen(Restaurant $restaurant, bool $isOpen): void
    {
        $query = DB::table('restaurant_status')->where('restaurant_id', $restaurant->id);

        if ($query->exists()) {
            $query->update(['is_open' => $isOpen, 'updated_at' => now()]);
        } else {
            DB::table('restaurant_status')->insert([
                'restaurant_id' => $restaurant->id,
                'is_open' => $isOpen,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function getOpeningTime(Restaurant $restaurant, ?CarbonInterface $at = null): ?string
    {
        $radnoVreme = $this->hoursForDay($restaurant, $this->now($at)->dayOfWeek);

        // Ako nema zapisa ili je vreme NULL
        if (! $radnoVreme || empty($radnoVreme->otvara_se)) {
            return null;
        }

        // Vraća samo HH:MM format
        return substr($radnoVreme->otvara_se, 0, 5);
    }

    /**
     * Poruka za baner na sajtu kada lokal ne radi (null kada radi).
     */
    public function getClosedMessage(Restaurant $restaurant, ?CarbonInterface $at = null): ?string
    {
        if ($this->isRestaurantOpen($restaurant, $at)) {
            return null;
        }

        if (! $restaurant->is_active || $this->isManuallyClosed($restaurant)) {
            return 'Nažalost, lokal je trenutno zatvoren.';
        }

        $radnoVreme = $this->hoursForDay($restaurant, $this->now($at)->dayOfWeek);

        if (! $radnoVreme || empty($radnoVreme->otvara_se) || empty($radnoVreme->zatvara_se)) {
            return 'Nažalost, lokal danas ne radi.';
        }

        $otvara = substr($radnoVreme->otvara_se, 0, 5);
        $zatvara = substr($radnoVreme->zatvara_se, 0, 5);

        return "Nažalost, lokal je trenutno zatvoren. Radno vreme danas je {$otvara} - {$zatvara}h.";
    }

    /**
     * Vraća informaciju o statusu restorana
     * koristi se na stranici "izaberi lokal"
     *
     * @return array{open: bool, message: string}
     */
    public function getStatusMessage(Restaurant $restaurant): array
    {
        $isOpen = $this->isRestaurantOpen($restaurant);

        if ($isOpen) {
            return [
                'open' => true,
                'message' => '🟢 Otvoreno',
            ];
        }

        if ($this->isManuallyClosed($restaurant)) {
            return [
                'open' => false,
                'message' => '🔴 Trenutno zatvoreno',
            ];
        }

        $openingTime = $this->getOpeningTime($restaurant);

        // Ako nema radnog vremena za danas
        if (! $openingTime) {
            return [
                'open' => false,
                'message' => '🔴 Danas ne radi',
            ];
        }

        return [
            'open' => false,
            'message' => '🔴 Zatvoreno – otvara se u '.$openingTime,
        ];
    }

    /**
     * Interval rada za dati dan (početak dana), ili null ako lokal taj dan ne radi.
     *
     * @return array{opens: CarbonInterface, closes: CarbonInterface}|null
     */
    private function openingWindow(Restaurant $restaurant, CarbonInterface $day): ?array
    {
        $radnoVreme = $this->hoursForDay($restaurant, $day->dayOfWeek);

        // Ako nema unosa ili su vremena NULL → restoran ne radi taj dan
        if (! $radnoVreme || empty($radnoVreme->otvara_se) || empty($radnoVreme->zatvara_se)) {
            return null;
        }

        try {
            $opens = $day->copy()->setTimeFromTimeString($radnoVreme->otvara_se);
            $closes = $day->copy()->setTimeFromTimeString($radnoVreme->zatvara_se);
        } catch (\Exception $e) {
            return null;
        }

        // Zatvaranje posle ponoći (ili 24h rad) → zatvara se sledećeg dana
        if ($closes->lessThanOrEqualTo($opens)) {
            $closes = $closes->addDay();
        }

        return ['opens' => $opens, 'closes' => $closes];
    }

    private function hoursForDay(Restaurant $restaurant, int $dayOfWeek): ?RadnoVreme
    {
        return RadnoVreme::where('restaurant_id', $restaurant->id)
            ->where('dan', $dayOfWeek)
            ->first();
    }

    private function now(?CarbonInterface $at): CarbonInterface
    {
        return $at ? Carbon::instance($at) : Carbon::now();
    }
}
