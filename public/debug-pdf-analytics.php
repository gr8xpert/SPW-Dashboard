<?php
/**
 * Debug PDF Analytics
 * Check if pdf_download events are being received
 *
 * Access: /debug-pdf-analytics.php?token=debug2026&domain=c2cproperty.com
 */

$SECRET_TOKEN = 'debug2026';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    die('Access denied. Use ?token=debug2026&domain=c2cproperty.com');
}

header('Content-Type: text/html; charset=utf-8');

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Client;
use App\Models\WidgetAnalytic;
use Illuminate\Support\Facades\DB;

$domain = $_GET['domain'] ?? 'c2cproperty.com';

echo "<pre style='font-family: monospace; background: #1e1e1e; color: #d4d4d4; padding: 20px;'>";
echo "<h2 style='color: #569cd6;'>PDF Analytics Debug for: {$domain}</h2>\n\n";

// 1. Check client exists
$client = Client::where('domain', $domain)->first();
if (!$client) {
    echo "<span style='color: #f44747;'>ERROR: Client not found for domain: {$domain}</span>\n";
    echo "</pre>";
    exit;
}
echo "<span style='color: #4ec9b0;'>Client found:</span> ID={$client->id}, Name={$client->company_name}\n\n";

// 2. Check widget_analytics table structure
echo "<span style='color: #569cd6;'>--- Table Structure ---</span>\n";
$columns = DB::select("SHOW COLUMNS FROM widget_analytics WHERE Field = 'event_type'");
if ($columns) {
    echo "event_type column: " . $columns[0]->Type . "\n";
    if (strpos($columns[0]->Type, 'pdf_download') !== false) {
        echo "<span style='color: #4ec9b0;'>✓ pdf_download is in enum</span>\n";
    } else {
        echo "<span style='color: #f44747;'>✗ pdf_download NOT in enum!</span>\n";
        echo "Run: ALTER TABLE widget_analytics MODIFY COLUMN event_type ENUM('search','property_view','card_click','wishlist_add','inquiry','share','pdf_download')\n";
    }
}
echo "\n";

// 3. Count events by type for this client
echo "<span style='color: #569cd6;'>--- Event Counts (Last 7 Days) ---</span>\n";
$eventCounts = WidgetAnalytic::where('client_id', $client->id)
    ->where('created_at', '>=', now()->subDays(7))
    ->select('event_type', DB::raw('count(*) as count'))
    ->groupBy('event_type')
    ->get();

if ($eventCounts->isEmpty()) {
    echo "<span style='color: #dcdcaa;'>No events in last 7 days</span>\n";
} else {
    foreach ($eventCounts as $event) {
        $color = $event->event_type === 'pdf_download' ? '#4ec9b0' : '#d4d4d4';
        echo "<span style='color: {$color};'>{$event->event_type}: {$event->count}</span>\n";
    }
}
echo "\n";

// 4. Check for pdf_download events specifically
echo "<span style='color: #569cd6;'>--- PDF Download Events ---</span>\n";
$pdfEvents = WidgetAnalytic::where('client_id', $client->id)
    ->where('event_type', 'pdf_download')
    ->orderBy('created_at', 'desc')
    ->limit(10)
    ->get();

if ($pdfEvents->isEmpty()) {
    echo "<span style='color: #dcdcaa;'>No pdf_download events found</span>\n";
} else {
    echo "Found {$pdfEvents->count()} pdf_download events:\n";
    foreach ($pdfEvents as $event) {
        echo "  - {$event->created_at}: " . ($event->event_data ?? 'no data') . "\n";
    }
}
echo "\n";

// 5. Check all recent events
echo "<span style='color: #569cd6;'>--- Last 20 Events (All Types) ---</span>\n";
$recentEvents = WidgetAnalytic::where('client_id', $client->id)
    ->orderBy('created_at', 'desc')
    ->limit(20)
    ->get();

if ($recentEvents->isEmpty()) {
    echo "<span style='color: #f44747;'>No events found at all!</span>\n";
    echo "This means events are NOT reaching the dashboard API.\n";
    echo "\nPossible causes:\n";
    echo "1. analytics-track.php is not forwarding to dashboard API\n";
    echo "2. Widget analytics endpoint is misconfigured\n";
    echo "3. CORS or network issues\n";
} else {
    foreach ($recentEvents as $event) {
        $color = $event->event_type === 'pdf_download' ? '#4ec9b0' : '#9cdcfe';
        echo "<span style='color: {$color};'>[{$event->created_at}] {$event->event_type}</span>";
        if ($event->event_data) {
            $data = json_decode($event->event_data, true);
            if ($data) {
                echo " - " . json_encode($data);
            }
        }
        echo "\n";
    }
}
echo "\n";

// 6. Check WIDGET_ANALYTICS_URL config
echo "<span style='color: #569cd6;'>--- Configuration ---</span>\n";
$analyticsUrl = config('smartmailer.widget_analytics_url', 'NOT SET');
echo "WIDGET_ANALYTICS_URL: {$analyticsUrl}\n";

// 7. Instructions
echo "\n<span style='color: #569cd6;'>--- Next Steps ---</span>\n";
echo "1. Check browser console on c2cproperty.com when clicking PDF\n";
echo "2. Look for '[RealtySoft] Analytics Event: click resource' message\n";
echo "3. Check Network tab for analytics-track.php request\n";
echo "4. Verify analytics-track.php was updated and deployed\n";

echo "</pre>";
