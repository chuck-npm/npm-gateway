<?php
declare(strict_types=1);

use NpmGateway\Services\DashboardPreviewMetrics;
use PHPUnit\Framework\TestCase;

final class DashboardPreviewMetricsTest extends TestCase
{
    public function testOnlyAuthorizedCurrentCommunitiesGetCards(): void
    {
        $properties = [];
        foreach (['BT','CF','FF','HR','MW','PP','PH','PM','SM','WP'] as $code) {
            $properties[] = ['property_code'=>$code, 'display_name'=>$code, 'slug'=>strtolower($code)];
        }
        $cards = DashboardPreviewMetrics::cards($properties);
        self::assertSame(['BT','CF','HR','MW','PP','PH','PM','SM','WP'], array_column($cards, 'name'));
        self::assertSame([$cards[1]], DashboardPreviewMetrics::cards([$properties[1], $properties[2]]));
    }

    public function testRentalMetricsPreserveMissingValuesAndZeroInventory(): void
    {
        $metrics = DashboardPreviewMetrics::metrics(80, 9, 3, 0);
        self::assertSame(6, $metrics['available']);
        self::assertSame(74, $metrics['occupied']);
        self::assertSame(92.5, $metrics['percentage']);
        self::assertSame(0.0, $metrics['ar']);
        self::assertNull(DashboardPreviewMetrics::metrics(0, 0, 0, null)['percentage']);
        $missing = DashboardPreviewMetrics::metrics(80, 9, null, null);
        foreach (['available', 'occupied', 'percentage', 'ar'] as $key) {
            self::assertNull($missing[$key]);
        }
    }
}
