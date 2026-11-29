<?php

namespace App\Services;

/**
 * Pretvara korpu iz sesije u podatke za prikaz (header i bočna korpa).
 * Sve cene dolaze iz PriceService::cartSummary() – ovde se ništa ne računa.
 */
class CartPresenter
{
    private const CUTLERY_LABELS = [
        'stapici' => 'Štapići',
        'plasticni' => 'Plastični pribor',
        'bez' => 'Bez pribora',
    ];

    public function __construct(private PriceService $priceService) {}

    /**
     * Korpa za lokal i tip porudžbine iz sesije.
     *
     * @param  array<int, array<string, mixed>>  $cart
     * @return array{
     *     items: list<array<string, mixed>>,
     *     count: int,
     *     products_total: float,
     *     discount_total: float,
     *     order_type: string
     * }
     */
    public function forSession(array $cart): array
    {
        return $this->present(
            $cart,
            $this->priceService->currentRestaurantId(),
            $this->priceService->currentOrderType()
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $cart
     * @return array{
     *     items: list<array<string, mixed>>,
     *     count: int,
     *     products_total: float,
     *     discount_total: float,
     *     order_type: string
     * }
     */
    public function present(array $cart, ?int $restaurantId, string $orderType): array
    {
        $summary = $this->priceService->cartSummary($cart, $restaurantId, $orderType);

        $items = [];

        foreach ($summary['items'] as $index => $line) {
            $product = $line['product'];
            $details = $line['details'];
            $breakdown = $line['breakdown'];
            $addOnNames = array_column($breakdown['addons'], 'name');
            $cutlery = $details['cutlery'] ?? null;

            $options = array_values(array_filter([
                ! empty($details['size']) ? 'Veličina: '.ucfirst((string) $details['size']) : null,
                ! empty($details['sos']) ? 'Sos: '.$details['sos'] : null,
                ! empty($details['meat']) ? 'Meso: '.$details['meat'] : null,
                ! empty($details['spice']) ? 'Ljutina: '.$details['spice'] : null,
                ($details['mix_rice'] ?? null) === 'da' ? 'Pirinač: meša se' : null,
                ($details['mix_rice'] ?? null) === 'ne' ? 'Pirinač: ne meša se' : null,
                $addOnNames !== [] ? 'Dodaci: '.implode(', ', $addOnNames) : null,
                $cutlery && $cutlery !== 'bez' ? 'Pribor: '.(self::CUTLERY_LABELS[$cutlery] ?? $cutlery) : null,
            ]));

            $items[] = [
                'index' => (int) $index,
                'product_id' => (int) $product->id,
                'name' => (string) $product->name,
                'image_url' => $product->image_url,
                'quantity' => (int) $breakdown['quantity'],
                'options' => $options,
                'notes' => (string) ($details['notes'] ?? ''),
                // Izabrane opcije za brzu izmenu (modal se otvara popunjen)
                'details' => [
                    'size' => $details['size'] ?? null,
                    'sos' => $details['sos'] ?? null,
                    'meat' => $details['meat'] ?? null,
                    'spice' => $details['spice'] ?? null,
                    'addons' => array_column($breakdown['addons'], 'id'),
                    'mix_rice' => $details['mix_rice'] ?? null,
                    'cutlery' => $cutlery,
                    'notes' => $details['notes'] ?? null,
                ],
                'base_price' => $breakdown['base_price'],
                'discounted_price' => $breakdown['discounted_price'],
                'unit_price' => $breakdown['unit_price'],
                'line_total' => $breakdown['line_total'],
            ];
        }

        return [
            'items' => $items,
            'count' => count($cart),
            'products_total' => $summary['products_total'],
            'discount_total' => $summary['discount_total'],
            'order_type' => $orderType,
        ];
    }
}
