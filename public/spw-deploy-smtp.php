<?php
/**
 * One-shot deploy script for the per-client SMTP feature.
 *
 * Runs: php artisan migrate, view:clear, config:clear, route:clear.
 *
 * Usage:
 *   1. Upload this file to public/spw-deploy-smtp.php on the dashboard server.
 *   2. Browse: https://sm.smartpropertywidget.com/spw-deploy-smtp.php?token=spw-smtp-deploy-2026-06-29
 *   3. Verify output (look for "Done" at the bottom).
 *   4. Script self-deletes on success so it cannot be re-run.
 *
 * If self-delete fails, REMOVE THE FILE MANUALLY via your file manager.
 * Leaving it in place lets anyone who guesses the token re-run migrations
 * or trigger cache clears.
 */

declare(strict_types=1);

// ── Token check ────────────────────────────────────────────────────────
// Change this token before first run if you want a different one.
$EXPECTED_TOKEN = 'spw-smtp-deploy-2026-06-29';

if (($_GET['token'] ?? '') !== $EXPECTED_TOKEN) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Forbidden. Append ?token=... to the URL.\n";
    exit;
}

header('Content-Type: text/html; charset=utf-8');
echo "<!doctype html><meta charset=utf-8><title>SPW deploy: per-client SMTP</title>";
echo "<style>body{font-family:ui-monospace,Menlo,Consolas,monospace;max-width:900px;margin:2rem auto;padding:0 1rem;background:#0f172a;color:#e2e8f0}";
echo "h1{color:#38bdf8;font-size:1.25rem}h2{color:#fbbf24;font-size:1rem;margin-top:1.5rem}pre{background:#1e293b;padding:1rem;border-radius:6px;overflow-x:auto;white-space:pre-wrap;word-break:break-word}.ok{color:#4ade80}.err{color:#f87171}.warn{color:#fbbf24}</style>";
echo "<h1>SPW deploy — per-client SMTP feature</h1>";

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

// ── 0. Heal orphaned migrations ───────────────────────────────────────
// A migration is "orphaned" when its target column already exists in the DB
// but the `migrations` table has no record of it running (typically caused by
// a manual ALTER TABLE, restored backup, or partial environment sync). Without
// healing, `php artisan migrate` re-tries the migration and fails with
// "Duplicate column", blocking every later migration including ours.
//
// We detect this for known offenders and insert the migrations row so artisan
// treats them as already-applied. The actual schema is untouched.
echo "<h2>Pre-migrate heal check</h2>";
try {
    $brokenMigrations = [
        // migration name (without .php) => list of columns that prove it ran
        '2026_03_10_000001_add_location_hierarchy_types_to_clients' => [
            ['table' => 'clients', 'column' => 'location_parent_type'],
        ],
    ];

    $healedAny = false;
    echo "<pre>";
    foreach ($brokenMigrations as $migration => $signatures) {
        $recorded = Illuminate\Support\Facades\DB::table('migrations')
            ->where('migration', $migration)
            ->exists();

        if ($recorded) {
            echo "skip      {$migration} (already recorded)\n";
            continue;
        }

        $allColumnsExist = true;
        foreach ($signatures as $sig) {
            if (!Illuminate\Support\Facades\Schema::hasColumn($sig['table'], $sig['column'])) {
                $allColumnsExist = false;
                break;
            }
        }

        if (!$allColumnsExist) {
            echo "skip      {$migration} (columns missing — will be applied normally)\n";
            continue;
        }

        $nextBatch = ((int) Illuminate\Support\Facades\DB::table('migrations')->max('batch')) + 1;
        Illuminate\Support\Facades\DB::table('migrations')->insert([
            'migration' => $migration,
            'batch'     => $nextBatch,
        ]);
        echo "<span class='warn'>HEALED</span>    {$migration} (column existed; marked as applied in batch {$nextBatch})\n";
        $healedAny = true;
    }
    echo "</pre>";

    if (!$healedAny) {
        echo "<p>No orphaned migrations needed healing.</p>";
    }
} catch (Throwable $e) {
    echo "<pre class='err'>Heal step threw: " . htmlspecialchars($e->getMessage()) . "</pre>";
    $allOk = false;
}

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
// --force = required outside local environment (skips the y/N prompt).
$allOk = runArtisan('migrate', ['--force' => true]) && $allOk;

// ── 2. Clear compiled views (new partials must register) ──────────────
$allOk = runArtisan('view:clear') && $allOk;

// ── 3. Clear config cache (new routes + mailer name resolution) ───────
$allOk = runArtisan('config:clear') && $allOk;

// ── 4. Clear route cache (new SMTP routes) ────────────────────────────
$allOk = runArtisan('route:clear') && $allOk;

// ── 5. Verify new SMTP routes registered (quick sanity check) ─────────
echo "<h2>New SMTP routes (should list ~10)</h2>";
try {
    $routes = collect(app('router')->getRoutes())->filter(function ($r) {
        $name = $r->getName() ?? '';
        return str_contains($name, 'smtp') || str_contains($name, 'inquiry-smtp');
    })->map(function ($r) {
        return strtoupper(implode('|', $r->methods())) . "  " . $r->uri() . "  (" . ($r->getName() ?? '') . ")";
    })->values();

    if ($routes->isEmpty()) {
        echo "<pre class='err'>NO smtp routes found — routes/web.php upload may have failed.</pre>";
        $allOk = false;
    } else {
        echo "<pre>" . htmlspecialchars($routes->implode("\n")) . "</pre>";
    }
} catch (Throwable $e) {
    echo "<pre class='err'>Route inspection failed: " . htmlspecialchars($e->getMessage()) . "</pre>";
}

// ── 6. Verify migrated columns ────────────────────────────────────────
echo "<h2>Schema check</h2>";
try {
    $hasTransport      = Illuminate\Support\Facades\Schema::hasColumn('smtp_accounts', 'transport');
    $hasCredentials    = Illuminate\Support\Facades\Schema::hasColumn('smtp_accounts', 'credentials_encrypted');
    $hasPurpose        = Illuminate\Support\Facades\Schema::hasColumn('smtp_accounts', 'purpose');
    $hasLastTestAt     = Illuminate\Support\Facades\Schema::hasColumn('smtp_accounts', 'last_test_at');
    $hasClientInquiry  = Illuminate\Support\Facades\Schema::hasColumn('clients', 'inquiry_smtp_account_id');

    $checks = [
        'smtp_accounts.transport'              => $hasTransport,
        'smtp_accounts.credentials_encrypted'  => $hasCredentials,
        'smtp_accounts.purpose'                => $hasPurpose,
        'smtp_accounts.last_test_at'           => $hasLastTestAt,
        'clients.inquiry_smtp_account_id'      => $hasClientInquiry,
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

// ── Final status + self-delete ────────────────────────────────────────
if ($allOk) {
    echo "<h2 class='ok'>Done — deployment successful.</h2>";

    if (@unlink(__FILE__)) {
        echo "<p class='ok'>This script has self-deleted. Reload this URL to confirm it returns 404.</p>";
    } else {
        echo "<p class='warn'>WARN: Self-delete failed. <strong>Delete public/spw-deploy-smtp.php manually now</strong> — leaving it in place lets anyone with the token re-run migrations.</p>";
    }
} else {
    echo "<h2 class='err'>Deployment had errors — see above. NOT self-deleting so you can retry.</h2>";
    echo "<p class='warn'>Fix the failing step, then reload this URL with the same token to re-run.</p>";
}
