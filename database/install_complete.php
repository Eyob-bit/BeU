<?php
/**
 * BeU Delivery – Complete Database Installer
 * Run once at: http://localhost/BeU/database/install_complete.php
 */
require_once __DIR__ . '/../includes/db.php';

$messages = [];
$errors   = [];

function run_sql($conn, $sql, &$msgs, &$errs, $label = '') {
    // Split on semicolons, skip blanks/comments
    $statements = array_filter(
        array_map('trim', explode(';', $sql)),
        fn($s) => !empty($s) && strpos(ltrim($s), '--') !== 0
    );
    foreach ($statements as $st) {
        if (!mysqli_query($conn, $st)) {
            $err = mysqli_error($conn);
            if (!str_contains($err, 'Duplicate') && !str_contains($err, 'already exists')) {
                $errs[] = ($label ? "[$label] " : '') . $err . " | SQL: " . substr($st, 0, 80);
            }
        } else {
            // silent ok
        }
    }
}

// Read schema files
$schema_sql = file_get_contents(__DIR__ . '/schema.sql');
$update_sql = file_get_contents(__DIR__ . '/update_schema.sql');

run_sql($conn, $schema_sql, $messages, $errors, 'schema');
run_sql($conn, $update_sql, $messages, $errors, 'update');

// Create upload directories
$dirs = [
    '../uploads/menu_items',
    '../uploads/store_images',
    '../uploads/profiles',
    '../uploads/merchants',
];
foreach ($dirs as $dir) {
    $path = __DIR__ . '/' . $dir;
    if (!is_dir($path)) {
        mkdir($path, 0755, true);
        $messages[] = "Created: $dir";
    }
}

// Create .htaccess to prevent direct PHP execution in uploads
$htaccess_content = "php_flag engine off\n";
foreach ($dirs as $dir) {
    $htfile = __DIR__ . '/' . $dir . '/.htaccess';
    if (!file_exists($htfile)) {
        file_put_contents($htfile, $htaccess_content);
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>BeU Delivery – Database Install</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
  <div class="card shadow">
    <div class="card-header bg-dark text-white">
      <h4 class="mb-0"><i class="bi bi-database me-2"></i>BeU Delivery – Database Installer</h4>
    </div>
    <div class="card-body">
      <?php if (!empty($errors)): ?>
      <div class="alert alert-warning">
        <h6>Warnings / Non-fatal errors:</h6>
        <ul class="mb-0">
          <?php foreach ($errors as $e): ?><li><code><?= htmlspecialchars($e) ?></code></li><?php endforeach; ?>
        </ul>
      </div>
      <?php endif; ?>

      <div class="alert alert-success">
        <i class="bi bi-check-circle me-2"></i>
        <strong>Installation complete!</strong>
        Database tables created/updated successfully.
      </div>

      <h6>Default Credentials:</h6>
      <table class="table table-sm table-bordered">
        <tr><th>Role</th><th>Email</th><th>Password</th></tr>
        <tr><td>Admin</td><td>admin@beudelivery.com</td><td>password</td></tr>
      </table>

      <div class="alert alert-danger mt-3">
        <i class="bi bi-shield-exclamation me-2"></i>
        <strong>Security:</strong> Delete or restrict access to this file after installation!
        Change the admin password immediately after first login.
      </div>

      <a href="../index.php" class="btn btn-dark">
        <i class="bi bi-house me-2"></i>Go to Homepage
      </a>
      <a href="../auth/login.php" class="btn btn-outline-dark ms-2">
        <i class="bi bi-box-arrow-in-right me-2"></i>Login as Admin
      </a>
    </div>
  </div>
</div>
</body>
</html>
