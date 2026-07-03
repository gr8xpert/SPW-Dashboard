<?php
/**
 * One-shot deploy script for the PDF lead-capture feature.
 *
 * Runs: php artisan migrate, view:clear, config:clear, route:clear, cache:clear.
 *
 * Usage:
 *   1. Upload this file to public/spw-deploy-pdf-lead.php on the dashboard server.
 *   2. Browse: https://sm.smartpropertywidget.com/spw-deploy-pdf-lead.php?token=spw-pdf-lead-2026-07-02
 *   3. Verify output (look for "Done" at the bottom).
 *   4. Script self-deletes on success so it cannot be re-run.
 *
 * If self-delete fails, REMOVE THE FILE MANUALLY via your file manager.
 * Leaving it in place lets anyone who guesses the token re-run migrations
 * or trigger cache clears.
 */

declare(strict_types=1);

// ── Token check ────────────────────────────────────────────────────────
$EXPECTED_TOKEN = 'spw-pdf-lead-2026-07-02';

if (($_GET['token'] ?? '') !== $EXPECTED_TOKEN) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Forbidden. Append ?token=... to the URL.\n";
    exit;
}

header('Content-Type: text/html; charset=utf-8');
echo "<!doctype html><meta charset=utf-8><title>SPW deploy: PDF lead capture</title>";
echo "<style>body{font-family:ui-monospace,Menlo,Consolas,monospace;max-width:900px;margin:2rem auto;padding:0 1rem;background:#0f172a;color:#e2e8f0}";
echo "h1{color:#38bdf8;font-size:1.25rem}h2{color:#fbbf24;font-size:1rem;margin-top:1.5rem}pre{background:#1e293b;padding:1rem;border-radius:6px;overflow-x:auto;white-space:pre-wrap;word-break:break-word}.ok{color:#4ade80}.err{color:#f87171}.warn{color:#fbbf24}</style>";
echo "<h1>SPW deploy — PDF lead-capture feature</h1>";

// ── Boot Laravel ───────────────────────────────────────────────────────
try {
    require __DIR__ . '/../vendor/autoload.php';
    $app = require __DIR__ . '/../bootstrap/app.php';

    /** @var Illuminate\Contracts\Console\Kernel $kernel */
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
} catch (Throwable $e) {
    echo "<h2 class='err'>Bootstrap failed</h2><pre class='err'>" . htmlspecialchars($e->getMessage()) . "</pre>";
    exit;
}

$allOk = true;

// ── Helper: run an artisan command, capture output, render. ───────────
function runArtisan(string $command, array $params = []): bool
{
    try {
        $exit = Illuminate\Support\Facades\Artisan::call($command, $params);
        $out = trim(Illuminate\Support\Facades\Artisan::output());
        $cls = $exit === 0 ? 'ok' : 'err';
        echo "<h2 class='$cls'>" . htmlspecialchars($command) . " (exit $exit)</h2>";
        echo "<pre>" . htmlspecialchars($out !== '' ? $out : '(no output)') . "</pre>";
        return $exit === 0;
    } catch (Throwable $e) {
        echo "<h2 class='err'>" . htmlspecialchars($command) . " threw</h2>";
        echo "<pre class='err'>" . htmlspecialchars($e->getMessage()) . "</pre>";
        return false;
    }
}

// ── 1. Migrate ────────────────────────────────────────────────────────
// The migration is idempotent (guarded with hasColumn checks) so re-running
// it after a partial failure is safe.
$allOk = runArtisan('migrate', ['--force' => true]) && $allOk;

// ── 2. Clear compiled views (new checkboxes in Blade must register) ──
$allOk = runArtisan('view:clear') && $allOk;

// ── 3. Clear config cache (new routes) ────────────────────────────────
$allOk = runArtisan('config:clear') && $allOk;

// ── 4. Clear route cache (new POST /capture-pdf-lead + GET signed download) ─
$allOk = runArtisan('route:clear') && $allOk;

// ── 5. Clear app cache (widget_config values often cached per-client) ─
$allOk = runArtisan('cache:clear') && $allOk;

// ── 6. Verify new routes registered ───────────────────────────────────
echo "<h2>New PDF-lead routes (expecting 2)</h2>";
try {
    $routes = collect(app('router')->getRoutes())->filter(function ($r) {
        $name = $r->getName() ?? '';
        $uri  = $r->uri();
        return $name === 'widget.capture-pdf-lead'
            || $name === 'widget.pdf.download'
            || str_contains($uri, 'capture-pdf-lead')
            || str_contains($uri, 'widget/pdf-download');
    })->map(function ($r) {
        return strtoupper(implode('|', $r->methods())) . "  " . $r->uri() . "  (" . ($r->getName() ?? '') . ")";
    })->values();

    if ($routes->count() < 2) {
        echo "<pre class='err'>Found " . $routes->count() . " route(s), expected 2 — routes upload may have failed.</pre>";
        $allOk = false;
    }
    echo "<pre>" . htmlspecialchars($routes->implode("\n")) . "</pre>";
} catch (Throwable $e) {
    echo "<pre class='err'>Route inspection failed: " . htmlspecialchars($e->getMessage()) . "</pre>";
}

// ── 7. Verify migrated columns ────────────────────────────────────────
echo "<h2>Schema check</h2>";
try {
    $checks = [
        'inquiries.type'    => Illuminate\Support\Facades\Schema::hasColumn('inquiries', 'type'),
        'inquiries.pdf_url' => Illuminate\Support\Facades\Schema::hasColumn('inquiries', 'pdf_url'),
    ];

    echo "<pre>";
    foreach ($checks as $col => $ok) {
        $mark = $ok ? "<span class='ok'>OK</span>" : "<span class='err'>MISSING</span>";
        echo "{$mark}  {$col}\n";
        if (!$ok) $allOk = false;
    }
    echo "</pre>";
} catch (Throwable $e) {
    echo "<pre class='err'>Schema check failed: " . htmlspecialchars($e->getMessage()) . "</pre>";
    $allOk = false;
}

// ── 8. Sanity check: Inquiry model accepts the new fields ─────────────
echo "<h2>Model fillable check</h2>";
try {
    $fillable = (new App\Models\Inquiry())->getFillable();
    $needsType = in_array('type', $fillable, true);
    $needsPdf  = in_array('pdf_url', $fillable, true);

    echo "<pre>";
    echo ($needsType ? "<span class='ok'>OK</span>" : "<span class='err'>MISSING</span>") . "  Inquiry::\$fillable contains 'type'\n";
    echo ($needsPdf  ? "<span class='ok'>OK</span>" : "<span class='err'>MISSING</span>") . "  Inquiry::\$fillable contains 'pdf_url'\n";
    echo "</pre>";

    if (!$needsType || !$needsPdf) {
        echo "<p class='err'>Inquiry.php upload may have failed — re-upload app/Models/Inquiry.php.</p>";
        $allOk = false;
    }
} catch (Throwable $e) {
    echo "<pre class='err'>Model check failed: " . htmlspecialchars($e->getMessage()) . "</pre>";
    $allOk = false;
}

// ── Final status + self-delete ────────────────────────────────────────
if ($allOk) {
    echo "<h2 class='ok'>Done — deployment successful.</h2>";
    echo "<p>Next step: enable the feature on a client via the admin edit page (checkbox: 'Gate PDF downloads behind lead-capture form') or the client's own widget config page (toggle: 'Gate PDF Downloads').</p>";

    if (@unlink(__FILE__)) {
        echo "<p class='ok'>This script has self-deleted. Reload this URL to confirm it returns 404.</p>";
    } else {
        echo "<p class='warn'>WARN: Self-delete failed. <strong>Delete public/spw-deploy-pdf-lead.php manually now</strong> — leaving it in place lets anyone with the token re-run migrations.</p>";
    }
} else {
    echo "<h2 class='err'>Deployment had errors — see above. NOT self-deleting so you can retry.</h2>";
    echo "<p class='warn'>Fix the failing step, then reload this URL with the same token to re-run.</p>";
}
