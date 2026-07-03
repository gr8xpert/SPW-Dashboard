<?php
/**
 * Add detail_floor_plans label to all languages
 * Run once: https://sm.smartpropertywidget.com/add-floor-plans-label.php?token=YOUR_SECRET
 */

$SECRET_TOKEN = 'deploy_labels_2026';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    die('Access denied');
}

require_once __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\DefaultLabel;

// Label translations for all languages
$translations = [
    'en_US' => 'Floor Plans',
    'en_GB' => 'Floor Plans',
    'es_ES' => 'Planos',
    'de_DE' => 'Grundrisse',
    'fr_FR' => 'Plans',
    'nl_NL' => 'Plattegronden',
    'it_IT' => 'Planimetrie',
    'pt_PT' => 'Plantas',
    'ru_RU' => 'Планировки',
    'pl_PL' => 'Rzuty',
    'sv_SE' => 'Planritningar',
    'da_DK' => 'Plantegninger',
    'fi_FI' => 'Pohjapiirrokset',
    'no_NO' => 'Plantegninger',
];

echo "<h2>Adding detail_floor_plans label to all languages</h2>";
echo "<pre>";

$count = 0;
foreach ($translations as $language => $value) {
    try {
        DefaultLabel::setLabel($language, 'detail_floor_plans', $value);
        echo "Added: {$language} => {$value}\n";
        $count++;
    } catch (Exception $e) {
        echo "ERROR ({$language}): " . $e->getMessage() . "\n";
    }
}

echo "\nDone! Added {$count} labels.\n";
echo "</pre>";

// Self-destruct instruction
echo "<p><strong>Remember to delete this file after running!</strong></p>";
