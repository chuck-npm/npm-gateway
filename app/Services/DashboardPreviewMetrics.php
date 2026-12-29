<?php
declare(strict_types=1);

namespace NpmGateway\Services;

final class DashboardPreviewMetrics
{
    // Temporary examples keyed by Gateway property code. Only these communities are in the preview.
    // Total POHs, vacancies, preleased, current AR in dollars.
    private const DEMO = [
        'BT' => [124, 9, 4, 3240.50],
        'CF' => [86, 11, 3, 1875.00],
        'HR' => [152, 8, 5, 4610.25],
        'MW' => [98, 14, 4, 2780.00],
        'PP' => [112, 7, 2, 1950.75],
        'PH' => [76, 5, 3, 1425.00],
        'PM' => [135, 16, 5, 3860.00],
        'SM' => [92, 10, 6, 2210.50],
        'WP' => [168, 12, 7, 5125.00],
    ];

    public static function cards(array $authorizedCommunities): array
    {
        $cards = [];
        foreach ($authorizedCommunities as $property) {
            $code = $property['property_code'];
            if (!isset(self::DEMO[$code])) continue;
            $cards[] = [
                'name' => $property['display_name'],
                'slug' => $property['slug'],
                ...self::metrics(...self::DEMO[$code]),
            ];
        }
        return $cards;
    }

    public static function metrics(?int $total, ?int $vacancies, ?int $preleased, ?float $ar): array
    {
        $available = $vacancies !== null && $preleased !== null ? $vacancies - $preleased : null;
        $occupied = $total !== null && $available !== null ? $total - $available : null;
        $percentage = $total > 0 && $occupied !== null ? $occupied / $total * 100 : null;
        return compact('total', 'vacancies', 'preleased', 'available', 'occupied', 'percentage', 'ar');
    }
}
