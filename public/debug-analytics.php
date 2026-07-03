<?php
/**
 * Debug Analytics Data Flow
 * Access: /debug-analytics.php?token=debug2026&domain=smartpropertywidget.com
 * DELETE THIS FILE AFTER USE!
 */

if (($_GET['token'] ?? '') !== 'debug2026') {
    die('Access denied. Use ?token=debug2026');
}

header('Content-Type: text/plain');

$domain = $_GET['domain'] ?? 'smartpropertywidget.com';
$period = $_GET['period'] ?? '30';

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Services\WidgetAnalyticsService;

echo "=== Debug Analytics Data Flow ===\n\n";
echo "Domain: $domain\n";
echo "Period: $period\n\n";

// Check config
$analyticsUrl = config('smartmailer.widget_analytics_url');
echo "=== Config ===\n";
echo "WIDGET_ANALYTICS_URL: " . ($analyticsUrl ?: 'NOT SET') . "\n\n";

if (!$analyticsUrl) {
    echo "ERROR: WIDGET_ANALYTICS_URL is not configured in .env\n";
    exit;
}

// Get data from service
$service = new WidgetAnalyticsService();
$data = $service->getAllAnalytics($domain, $period);

echo "=== Raw Service Response ===\n";
echo "Error: " . ($data['error'] ? 'YES' : 'NO') . "\n\n";

echo "=== Summary Response ===\n";
print_r($data['summary']);

echo "\n=== Extracted Stats ===\n";
$summary = $data['summary']['stats'] ?? [];
echo "searches: " . ($summary['searches'] ?? 'N/A') . "\n";
echo "property_views: " . ($summary['property_views'] ?? 'N/A') . "\n";
echo "card_clicks: " . ($summary['card_clicks'] ?? 'N/A') . "\n";
echo "wishlist_adds: " . ($summary['wishlist_adds'] ?? 'N/A') . "\n";
echo "inquiries: " . ($summary['inquiries'] ?? 'N/A') . "\n";
echo "pdf_downloads: " . ($summary['pdf_downloads'] ?? 'N/A') . "\n";
echo "video_views: " . ($summary['video_views'] ?? 'N/A') . "\n";
echo "tour_views: " . ($summary['tour_views'] ?? 'N/A') . "\n";

echo "\n=== Done ===\n";
echo "DELETE THIS FILE AFTER TESTING!\n";
