<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeliveryZone;
use App\Models\RadnoVreme;
use App\Models\Restaurant;
use App\Models\RestaurantContact;
use App\Services\RestaurantStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Podešavanja lokala: podaci i kontakt, radno vreme i dostava.
 *
 * Lokal se UVEK uzima iz sesije: admin je zaključan na svoj lokal (RestrictAdminToRestaurant),
 * editor menja lokal izabran u header-u. ID lokala iz zahteva se nikad ne koristi.
 */
class RestaurantSettingsController extends Controller
{
    /** Dani od ponedeljka do nedelje (radno_vreme.dan: 0 = nedelja, kao Carbon dayOfWeek). */
    public const DAYS = [1 => 'Ponedeljak', 2 => 'Utorak', 3 => 'Sreda', 4 => 'Četvrtak', 5 => 'Petak', 6 => 'Subota', 0 => 'Nedelja'];

    public function edit(RestaurantStatusService $restaurantStatusService): View|RedirectResponse
    {
        $restaurant = $this->currentRestaurant();

        if (! $restaurant) {
            return redirect()->route('admin.dashboard')->with('error', 'Izaberite lokal u header-u.');
        }

        $hours = RadnoVreme::where('restaurant_id', $restaurant->id)->get()->keyBy('dan');

        return view('admin.restaurant.settings', [
            'restaurant' => $restaurant,
            'contact' => RestaurantContact::where('restaurant_id', $restaurant->id)->first(),
            'days' => self::DAYS,
            'hours' => $hours,
            'zones' => DeliveryZone::where('restaurant_id', $restaurant->id)->orderBy('minimum_amount')->orderBy('id')->get(),
            'manuallyOpen' => ! $restaurantStatusService->isManuallyClosed($restaurant),
            'acceptingOrders' => $restaurantStatusService->isRestaurantOpen($restaurant),
        ]);
    }

    /**
     * Naziv lokala i kontakt podaci (prikazuju se na sajtu: kontakt stranica i footer).
     */
    public function updateDetails(Request $request): RedirectResponse
    {
        $restaurant = $this->currentRestaurantOrFail();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+()\/\-\s]{6,30}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'working_hours' => ['nullable', 'string', 'max:100'],
        ], [
            'phone.regex' => 'Telefon može da sadrži samo cifre, razmake i znakove + ( ) / -.',
            'email.email' => 'Unesite ispravnu email adresu.',
        ]);

        $restaurant->update(['name' => $validated['name']]);

        RestaurantContact::updateOrCreate(
            ['restaurant_id' => $restaurant->id],
            [
                'address' => $validated['address'],
                'phone' => $validated['phone'],
                'email' => $validated['email'] ?? null,
                'working_hours' => $validated['working_hours'] ?? null,
            ]
        );

        return $this->backTo('details', 'Podaci lokala su sačuvani.');
    }

    /**
     * Radno vreme po danima. Zatvoren dan = prazna vremena. Zatvaranje posle ponoći je dozvoljeno
     * (npr. 18:00–02:00) – RestaurantStatusService ga računa kao isti radni dan.
     */
    public function updateHours(Request $request): RedirectResponse
    {
        $restaurant = $this->currentRestaurantOrFail();

        $rules = [];
        foreach (array_keys(self::DAYS) as $day) {
            $rules["hours.$day.closed"] = ['nullable', 'boolean'];
            $rules["hours.$day.opens"] = ['nullable', 'date_format:H:i'];
            $rules["hours.$day.closes"] = ['nullable', 'date_format:H:i'];
        }

        $validated = $request->validate($rules, [
            'hours.*.opens.date_format' => 'Vreme otvaranja mora biti u formatu HH:MM.',
            'hours.*.closes.date_format' => 'Vreme zatvaranja mora biti u formatu HH:MM.',
        ]);

        $errors = [];
        $rows = [];

        foreach (self::DAYS as $day => $label) {
            $input = $validated['hours'][$day] ?? [];
            $closed = (bool) ($input['closed'] ?? false);
            $opens = $input['opens'] ?? null;
            $closes = $input['closes'] ?? null;

            if (! $closed && (! $opens || ! $closes)) {
                $errors["hours.$day.opens"] = "{$label}: unesite vreme otvaranja i zatvaranja ili označite da je zatvoreno.";

                continue;
            }

            $rows[$day] = $closed ? [null, null] : [$opens.':00', $closes.':00'];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        foreach ($rows as $day => [$opens, $closes]) {
            $hours = RadnoVreme::firstOrNew(['restaurant_id' => $restaurant->id, 'dan' => $day]);
            $hours->restaurant_id = $restaurant->id;
            $hours->dan = $day;
            $hours->otvara_se = $opens;
            $hours->zatvara_se = $closes;
            $hours->save();
        }

        return $this->backTo('hours', 'Radno vreme je sačuvano.');
    }

    /**
     * Dostava: da li lokal naplaćuje dostavu i cena/minimum postojećih zona.
     * Granice zona (poligoni) se ne menjaju ovde.
     */
    public function updateDelivery(Request $request): RedirectResponse
    {
        $restaurant = $this->currentRestaurantOrFail();

        $validated = $request->validate([
            'charges_delivery' => ['nullable', 'boolean'],
            'zones' => ['nullable', 'array'],
            'zones.*.price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'zones.*.minimum' => ['required', 'integer', 'min:0', 'max:1000000'],
        ], [
            'zones.*.price.*' => 'Cena dostave mora biti broj od 0 do 100.000.',
            'zones.*.minimum.*' => 'Minimalni iznos mora biti ceo broj od 0 naviše.',
        ]);

        $restaurant->update(['charges_delivery' => $request->boolean('charges_delivery')]);

        // Menjaju se samo zone OVOG lokala – zone drugih lokala se ignorišu čak i ako im se pošalje ID
        $zones = DeliveryZone::where('restaurant_id', $restaurant->id)
            ->whereIn('id', array_map('intval', array_keys($validated['zones'] ?? [])))
            ->get();

        foreach ($zones as $zone) {
            $zone->update([
                'price' => $validated['zones'][$zone->id]['price'],
                'minimum_amount' => (int) $validated['zones'][$zone->id]['minimum'],
            ]);
        }

        return $this->backTo('delivery', 'Podešavanja dostave su sačuvana.');
    }

    private function currentRestaurant(): ?Restaurant
    {
        return Restaurant::find(session('restaurant_id'));
    }

    private function currentRestaurantOrFail(): Restaurant
    {
        $restaurant = $this->currentRestaurant();

        abort_unless($restaurant, 400, 'Lokal nije izabran.');

        return $restaurant;
    }

    private function backTo(string $section, string $message): RedirectResponse
    {
        return redirect()->to(route('admin.restaurant.settings').'#'.$section)->with('success', $message);
    }
}
