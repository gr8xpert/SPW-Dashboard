<?php
/**
 * Manage Client Users - View, Verify, and Create
 *
 * Features:
 * - List all clients with their users
 * - Verify ALL unverified users with one click
 * - Verify individual users
 * - Create new users for any client
 *
 * Access: /manage-client-users.php?token=manage2026
 * DELETE THIS FILE WHEN SMTP IS CONFIGURED
 */

$SECRET_TOKEN = 'manage2026';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    http_response_code(403);
    die('Access denied. Use ?token=manage2026');
}

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

$message = '';
$error = '';
$action = $_POST['action'] ?? $_GET['action'] ?? null;

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verify ALL unverified users
    if ($action === 'verify_all') {
        $count = User::whereNull('email_verified_at')->update([
            'email_verified_at' => now()
        ]);
        $message = "Verified {$count} users!";
    }

    // Verify single user
    if ($action === 'verify_user' && !empty($_POST['user_id'])) {
        $user = User::find($_POST['user_id']);
        if ($user) {
            $user->email_verified_at = now();
            $user->save();
            $message = "Verified user: {$user->email}";
        }
    }

    // Create new user
    if ($action === 'create_user') {
        $clientId = $_POST['client_id'] ?? null;
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? 'admin';

        if ($clientId && $name && $email && $password) {
            $existing = User::where('email', $email)->first();
            if ($existing) {
                $error = "Email already exists: {$email}";
            } else {
                $client = Client::find($clientId);
                if ($client) {
                    $user = User::create([
                        'client_id' => $clientId,
                        'name' => $name,
                        'email' => $email,
                        'password' => Hash::make($password),
                        'role' => $role,
                        'status' => 'active',
                    ]);
                    // Set email_verified_at separately (not in $fillable)
                    $user->email_verified_at = now();
                    $user->save();
                    $message = "Created user: {$email} with password: {$password}";
                } else {
                    $error = "Client not found!";
                }
            }
        } else {
            $error = "All fields required!";
        }
    }

    // Create users for ALL clients without users
    if ($action === 'create_all_missing') {
        $clientsWithoutUsers = Client::doesntHave('users')->get();
        $created = [];
        foreach ($clientsWithoutUsers as $client) {
            $email = $client->owner_email ?: 'admin@' . preg_replace('/^www\./', '', $client->domain);
            $password = bin2hex(random_bytes(4));

            // Skip if email already exists
            if (User::where('email', $email)->exists()) {
                continue;
            }

            $user = User::create([
                'client_id' => $client->id,
                'name' => $client->company_name . ' Admin',
                'email' => $email,
                'password' => Hash::make($password),
                'role' => 'admin',
                'status' => 'active',
            ]);
            $user->email_verified_at = now();
            $user->save();

            $created[] = "{$client->company_name}: {$email} / {$password}";
        }
        if ($created) {
            $message = "Created " . count($created) . " users:\n" . implode("\n", $created);
        } else {
            $message = "All clients already have users!";
        }
    }
}

// Get all clients with users
$clients = Client::with(['users' => function($q) {
    $q->select('id', 'client_id', 'name', 'email', 'role', 'email_verified_at', 'status');
}])->orderBy('company_name')->get();

$unverifiedCount = User::whereNull('email_verified_at')->count();
$clientsWithoutUsers = Client::doesntHave('users')->count();

?>
<!DOCTYPE html>
<html>
<head>
    <title>Manage Client Users</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .verified { color: #198754; }
        .unverified { color: #dc3545; font-weight: bold; }
        .no-users { background: #fff3cd; }
        pre.credentials { background: #e9ecef; padding: 10px; border-radius: 5px; white-space: pre-wrap; }
    </style>
</head>
<body class="bg-light">
<div class="container-fluid py-4">
    <h2>Manage Client Users</h2>
    <p class="text-muted">Verify emails and create users for client dashboard access</p>

    <?php if ($message): ?>
        <div class="alert alert-success"><pre class="mb-0"><?= htmlspecialchars($message) ?></pre></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- Quick Actions -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">Quick Actions</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-auto">
                    <form method="POST" class="d-inline">
                        <input type="hidden" name="action" value="verify_all">
                        <button type="submit" class="btn btn-success" <?= $unverifiedCount == 0 ? 'disabled' : '' ?>>
                            Verify ALL Unverified Users (<?= $unverifiedCount ?>)
                        </button>
                    </form>
                </div>
                <div class="col-auto">
                    <form method="POST" class="d-inline">
                        <input type="hidden" name="action" value="create_all_missing">
                        <button type="submit" class="btn btn-warning" <?= $clientsWithoutUsers == 0 ? 'disabled' : '' ?>>
                            Create Users for Clients Without Users (<?= $clientsWithoutUsers ?>)
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Create New User -->
    <div class="card mb-4">
        <div class="card-header">Create New User</div>
        <div class="card-body">
            <form method="POST" class="row g-3">
                <input type="hidden" name="action" value="create_user">
                <div class="col-md-3">
                    <label class="form-label">Client</label>
                    <select name="client_id" class="form-select" required>
                        <option value="">-- Select --</option>
                        <?php foreach ($clients as $c): ?>
                            <option value="<?= $c->id ?>"><?= htmlspecialchars($c->company_name) ?> (<?= $c->domain ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Name</label>
                    <input type="text" name="name" class="form-control" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Password</label>
                    <input type="text" name="password" class="form-control" required value="<?= bin2hex(random_bytes(4)) ?>">
                </div>
                <div class="col-md-1">
                    <label class="form-label">Role</label>
                    <select name="role" class="form-select">
                        <option value="admin">Admin</option>
                        <option value="user">User</option>
                    </select>
                </div>
                <div class="col-md-1 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary">Create</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Client List -->
    <div class="card">
        <div class="card-header">All Clients (<?= $clients->count() ?>)</div>
        <div class="card-body p-0">
            <table class="table table-sm table-striped mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Client</th>
                        <th>Domain</th>
                        <th>Users</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($clients as $client): ?>
                    <tr class="<?= $client->users->isEmpty() ? 'no-users' : '' ?>">
                        <td><?= $client->id ?></td>
                        <td><strong><?= htmlspecialchars($client->company_name) ?></strong></td>
                        <td><small><?= $client->domain ?></small></td>
                        <td>
                            <?php if ($client->users->isEmpty()): ?>
                                <span class="text-warning">No users</span>
                            <?php else: ?>
                                <?php foreach ($client->users as $user): ?>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <span class="<?= $user->email_verified_at ? 'verified' : 'unverified' ?>">
                                            <?= $user->email_verified_at ? '&#10003;' : '&#10007;' ?>
                                        </span>
                                        <span><?= htmlspecialchars($user->email) ?></span>
                                        <small class="text-muted">(<?= $user->role ?>)</small>
                                        <?php if (!$user->email_verified_at): ?>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="action" value="verify_user">
                                                <input type="hidden" name="user_id" value="<?= $user->id ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-success py-0">Verify</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($client->users->isEmpty()): ?>
                                <small class="text-muted">Owner: <?= $client->owner_email ?: 'Not set' ?></small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <p class="text-center text-danger mt-4">
        <strong>DELETE THIS FILE</strong> when SMTP is configured or when not needed!
    </p>
</div>
</body>
</html>
