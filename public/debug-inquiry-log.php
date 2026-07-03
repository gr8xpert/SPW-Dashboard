<?php
/**
 * Quick debug viewer for inquiry logs
 * DELETE THIS FILE after debugging!
 */

$token = $_GET['token'] ?? '';
if ($token !== 'spwdebug2026') {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

header('Content-Type: text/html; charset=UTF-8');

$logDir = __DIR__ . '/../storage/logs';

// Find all log files
$logFiles = [];
if (is_dir($logDir)) {
    foreach (glob($logDir . '/*.log') as $f) {
        $logFiles[basename($f)] = $f;
    }
}

// Pick which file to read
$selectedFile = $_GET['file'] ?? '';
$logFile = null;

if ($selectedFile && isset($logFiles[$selectedFile])) {
    $logFile = $logFiles[$selectedFile];
} else {
    // Auto-pick: try daily format first, then single
    $today = date('Y-m-d');
    $candidates = [
        "laravel-{$today}.log",
        'laravel.log',
    ];
    foreach ($candidates as $c) {
        if (isset($logFiles[$c])) {
            $logFile = $logFiles[$c];
            $selectedFile = $c;
            break;
        }
    }
    // Fallback: most recent file
    if (!$logFile && !empty($logFiles)) {
        arsort($logFiles);
        $logFile = reset($logFiles);
        $selectedFile = key($logFiles);
    }
}

$lines = (int)($_GET['lines'] ?? 300);
$filter = $_GET['filter'] ?? 'inquiry';

$filtered = [];
if ($logFile && file_exists($logFile)) {
    $content = file_get_contents($logFile);
    $allLines = explode("\n", $content);
    $lastLines = array_slice($allLines, -$lines);

    if ($filter) {
        $filtered = array_filter($lastLines, function($line) use ($filter) {
            return stripos($line, $filter) !== false;
        });
    } else {
        $filtered = $lastLines;
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Inquiry Debug Log</title>
    <style>
        body { font-family: monospace; background: #1e1e1e; color: #d4d4d4; padding: 20px; }
        h2 { color: #569cd6; }
        .line { padding: 4px 8px; border-bottom: 1px solid #333; white-space: pre-wrap; word-break: break-all; font-size: 13px; }
        .line:hover { background: #2a2a2a; }
        .info { color: #4ec9b0; }
        .error { color: #f44747; }
        .warn { color: #dcdcaa; }
        .controls { margin-bottom: 20px; color: #888; }
        .controls a { color: #569cd6; margin-right: 15px; }
        .empty { color: #888; font-style: italic; padding: 20px; }
        .files { margin-bottom: 15px; padding: 10px; background: #2a2a2a; border-radius: 4px; }
        .files a { color: #dcdcaa; margin-right: 10px; text-decoration: none; }
        .files a.active { color: #4ec9b0; font-weight: bold; }
        .meta { color: #666; margin-bottom: 10px; }
    </style>
</head>
<body>
    <h2>Inquiry Debug Log</h2>

    <div class="files">
        <strong>Log files found:</strong><br>
        <?php if (empty($logFiles)): ?>
            <span style="color:#f44747;">No log files found in <?= htmlspecialchars($logDir) ?></span><br>
            <span style="color:#888;">is_dir: <?= is_dir($logDir) ? 'YES' : 'NO' ?></span><br>
            <span style="color:#888;">__DIR__: <?= __DIR__ ?></span>
        <?php else: ?>
            <?php foreach ($logFiles as $name => $path): ?>
                <a href="?token=spwdebug2026&file=<?= urlencode($name) ?>&filter=<?= urlencode($filter) ?>&lines=<?= $lines ?>"
                   class="<?= $name === $selectedFile ? 'active' : '' ?>">
                    <?= htmlspecialchars($name) ?> (<?= number_format(filesize($path) / 1024, 0) ?>KB)
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="controls">
        <a href="?token=spwdebug2026&file=<?= urlencode($selectedFile) ?>&lines=300&filter=inquiry">Inquiry</a>
        <a href="?token=spwdebug2026&file=<?= urlencode($selectedFile) ?>&lines=300&filter=recipient">Recipients</a>
        <a href="?token=spwdebug2026&file=<?= urlencode($selectedFile) ?>&lines=300&filter=ownerEmail">ownerEmail</a>
        <a href="?token=spwdebug2026&file=<?= urlencode($selectedFile) ?>&lines=300&filter=">All (last 300)</a>
        <br><br>
        Reading: <strong><?= htmlspecialchars($selectedFile ?: 'none') ?></strong> |
        Filter: <strong><?= htmlspecialchars($filter ?: 'none') ?></strong> |
        Matches: <strong><?= count($filtered) ?></strong>
    </div>

    <?php if (empty($filtered)): ?>
        <div class="empty">No matching log entries found. Submit a test inquiry and refresh.</div>
    <?php else: ?>
        <?php foreach ($filtered as $line): ?>
            <?php
                $class = 'line';
                if (stripos($line, 'error') !== false || stripos($line, 'ERROR') !== false) $class .= ' error';
                elseif (stripos($line, 'warning') !== false) $class .= ' warn';
                elseif (stripos($line, 'info') !== false) $class .= ' info';
            ?>
            <div class="<?= $class ?>"><?= htmlspecialchars($line) ?></div>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>
