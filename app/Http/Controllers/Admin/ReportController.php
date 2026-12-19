<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Services\RestaurantStatsService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Izveštaji lokala za izabrani period.
 * Admin uvek vidi samo svoj lokal (lokal iz sesije, RestrictAdminToRestaurant);
 * editor vidi lokal izabran u header-u ili sve lokale zajedno (scope=all).
 */
class ReportController extends Controller
{
    /**
     * @var array<string, string>
     */
    public const PERIODS = [
        'today' => 'Danas',
        'yesterday' => 'Juče',
        '7days' => 'Poslednjih 7 dana',
        '30days' => 'Poslednjih 30 dana',
        'custom' => 'Proizvoljan period',
    ];

    public const MAX_CUSTOM_DAYS = 366;

    public function index(Request $request, RestaurantStatsService $stats): View|RedirectResponse
    {
        $isEditor = $request->user()->role === 'editor';

        $validator = Validator::make($request->query(), [
            'period' => 'nullable|in:'.implode(',', array_keys(self::PERIODS)),
            'from' => 'nullable|required_if:period,custom|date_format:Y-m-d',
            'to' => 'nullable|required_if:period,custom|date_format:Y-m-d|after_or_equal:from',
            'scope' => 'nullable|in:all',
        ], [
            'from.required_if' => 'Unesite datum od.',
            'to.required_if' => 'Unesite datum do.',
            'to.after_or_equal' => 'Datum do ne može biti pre datuma od.',
        ]);

        $validator->after(function ($validator) use ($request) {
            if ($request->query('period') !== 'custom' || $validator->errors()->isNotEmpty()) {
                return;
            }

            $days = Carbon::parse($request->query('from'))->diffInDays(Carbon::parse($request->query('to'))) + 1;

            if ($days > self::MAX_CUSTOM_DAYS) {
                $validator->errors()->add('to', 'Period može imati najviše '.self::MAX_CUSTOM_DAYS.' dana.');
            }
        });

        // Neispravan unos → nazad na podrazumevani izveštaj (bez petlje preko back())
        if ($validator->fails()) {
            return redirect()->route('admin.reports')->withErrors($validator)->withInput();
        }

        $filters = $validator->validated();
        $period = $filters['period'] ?? '7days';
        [$from, $to] = $this->range($period, $filters['from'] ?? null, $filters['to'] ?? null);

        // Svi lokali zajedno – samo editor; adminu se parametar ignoriše
        $allRestaurants = $isEditor && ($filters['scope'] ?? null) === 'all';
        $restaurant = $allRestaurants ? null : Restaurant::find(session('restaurant_id'));

        if (! $allRestaurants && ! $restaurant) {
            return view('admin.reports.index', [
                'restaurant' => null,
                'allRestaurants' => false,
                'isEditor' => $isEditor,
                'period' => $period,
                'periods' => self::PERIODS,
                'from' => $from,
                'to' => $to,
                'report' => null,
            ]);
        }

        $report = $stats->report($restaurant?->id, $from, $to);

        return view('admin.reports.index', [
            'restaurant' => $restaurant,
            'allRestaurants' => $allRestaurants,
            'isEditor' => $isEditor,
            'period' => $period,
            'periods' => self::PERIODS,
            'from' => $from,
            'to' => $to,
            'report' => $report,
            'revenueMax' => max(1.0, (float) $report['by_day']->max('revenue')),
        ]);
    }

    /**
     * Početak i kraj perioda (vremenska zona aplikacije, config app.timezone).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function range(string $period, ?string $from, ?string $to): array
    {
        $today = Carbon::today();

        return match ($period) {
            'today' => [$today->copy(), $today->copy()],
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            '30days' => [$today->copy()->subDays(29), $today->copy()],
            'custom' => [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->startOfDay()],
            default => [$today->copy()->subDays(6), $today->copy()],
        };
    }
}
