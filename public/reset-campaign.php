<?php
/**
 * Reset campaign status to draft
 * Run: https://sm.smartpropertywidget.com/reset-campaign.php?token=spw-deploy-2026&id=1
 * Delete after use!
 */

$SECRET_TOKEN = 'spw-deploy-2026';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    http_response_code(403);
    die('Access denied');
}

if (!isset($_GET['id'])) {
    die('Usage: ?token=xxx&id=CAMPAIGN_ID');
}

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Campaign;

$campaign = Campaign::find($_GET['id']);

if (!$campaign) {
    die('Campaign not found');
}

echo "<pre>";
echo "Campaign: {$campaign->name}\n";
echo "Current status: {$campaign->status}\n";

$campaign->update(['status' => 'draft']);

echo "New status: draft\n";
echo "\nDone! You can now send the campaign.\n";
echo "\nREMEMBER: Delete this file after use!\n";
echo "</pre>";
