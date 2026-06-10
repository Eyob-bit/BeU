<?php
session_start();
require_once "../includes/db.php";
require_once "includes/auth_check.php";

$user_id = $_SESSION['user_id'];

// Get user data
$ustmt = mysqli_prepare($conn, "SELECT * FROM users WHERE id = ?");
mysqli_stmt_bind_param($ustmt, 'i', $user_id);
mysqli_stmt_execute($ustmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($ustmt));

// Get addresses
$astmt = mysqli_prepare($conn, "SELECT * FROM user_addresses WHERE user_id = ? ORDER BY is_default DESC");
mysqli_stmt_bind_param($astmt, 'i', $user_id);
mysqli_stmt_execute($astmt);
$addresses = mysqli_fetch_all(mysqli_stmt_get_result($astmt), MYSQLI_ASSOC);

// Handle profile update
$success = $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'update_profile') {
        $first = trim($_POST['first_name'] ?? '');
        $last  = trim($_POST['last_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        if (empty($first)) { $error = 'First name is required'; }
        else {
            $upd  = mysqli_prepare($conn, "UPDATE users SET first_name=?, last_name=?, phone=?, updated_at=NOW() WHERE id=?");
            mysqli_stmt_bind_param($upd, 'sssi', $first, $last, $phone, $user_id);
            if (mysqli_stmt_execute($upd)) {
                $_SESSION['user_name'] = $first . ' ' . $last;
                $success = 'Profile updated!';
                $user['first_name'] = $first; $user['last_name'] = $last; $user['phone'] = $phone;
            } else { $error = 'Update failed'; }
        }
    } elseif ($_POST['action'] === 'add_address') {
        $line1  = trim($_POST['address_line1'] ?? '');
        $city   = trim($_POST['city'] ?? '');
        $type   = $_POST['address_type'] ?? 'home';
        $instr  = trim($_POST['delivery_instructions'] ?? '');
        $is_def = isset($_POST['is_default']) ? 1 : 0;
        if (empty($line1) || empty($city)) { $error = 'Address and city are required'; }
        else {
            if ($is_def) mysqli_query($conn, "UPDATE user_addresses SET is_default=0 WHERE user_id=$user_id");
            $ins  = mysqli_prepare($conn, "INSERT INTO user_addresses (user_id, address_type, address_line1, city, delivery_instructions, is_default) VALUES (?,?,?,?,?,?)");
            mysqli_stmt_bind_param($ins, 'issssi', $user_id, $type, $line1, $city, $instr, $is_def);
            if (mysqli_stmt_execute($ins)) { $success = 'Address added!'; }
            else { $error = 'Failed to add address'; }
        }
    }
    // Reload addresses
    mysqli_stmt_execute($astmt);
    $addresses = mysqli_fetch_all(mysqli_stmt_get_result($astmt), MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile – BeU Delivery</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
body { background:#f5f5f5; }
.profile-avatar { width:80px; height:80px; border-radius:50%; background:#000; color:#fff; font-size:2rem; display:flex; align-items:center; justify-content:center; font-weight:700; }
.card { border:none; border-radius:12px; box-shadow:0 2px 12px rgba(0,0,0,.08); }
</style>
</head>
<body>
<?php include "../partials/navbar.php"; ?>
<div class="container py-5">
  <div class="row g-4">
    <div class="col-lg-4">
      <div class="card p-4 text-center">
        <div class="d-flex justify-content-center mb-3">
          <div class="profile-avatar"><?= strtoupper(substr($user['first_name'] ?? 'U', 0, 1)) ?></div>
        </div>
        <h4 class="fw-bold"><?= htmlspecialchars(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?></h4>
        <p class="text-muted"><?= htmlspecialchars($user['email'] ?? '') ?></p>
        <span class="badge bg-dark"><?= ucfirst($user['user_type'] ?? 'customer') ?></span>
      </div>
    </div>
    <div class="col-lg-8">
      <?php if ($success): ?><div class="alert alert-success"><?= $success ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert alert-danger"><?= $error ?></div><?php endif; ?>

      <!-- Profile Form -->
      <div class="card p-4 mb-4">
        <h5 class="fw-bold mb-3">Personal Information</h5>
        <form method="POST">
          <input type="hidden" name="action" value="update_profile">
          <div class="row g-3">
            <div class="col-6">
              <label class="form-label">First Name</label>
              <input type="text" name="first_name" class="form-control" value="<?= htmlspecialchars($user['first_name'] ?? '') ?>" required>
            </div>
            <div class="col-6">
              <label class="form-label">Last Name</label>
              <input type="text" name="last_name" class="form-control" value="<?= htmlspecialchars($user['last_name'] ?? '') ?>">
            </div>
            <div class="col-12">
              <label class="form-label">Phone</label>
              <input type="tel" name="phone" class="form-control" value="<?= htmlspecialchars($user['phone'] ?? '') ?>">
            </div>
            <div class="col-12">
              <label class="form-label">Email (read-only)</label>
              <input type="email" class="form-control" value="<?= htmlspecialchars($user['email'] ?? '') ?>" disabled>
            </div>
          </div>
          <button type="submit" class="btn btn-dark mt-3">Save Changes</button>
        </form>
      </div>

      <!-- Addresses -->
      <div class="card p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h5 class="fw-bold mb-0">Saved Addresses</h5>
          <button class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#addAddrModal">
            <i class="bi bi-plus me-1"></i>Add Address
          </button>
        </div>
        <?php if (empty($addresses)): ?>
        <p class="text-muted">No saved addresses yet.</p>
        <?php else: ?>
        <?php foreach ($addresses as $addr): ?>
        <div class="d-flex align-items-start gap-3 p-3 border rounded mb-2">
          <i class="bi bi-geo-alt-fill text-danger mt-1 fs-5"></i>
          <div class="flex-fill">
            <span class="badge bg-secondary mb-1"><?= ucfirst($addr['address_type']) ?></span>
            <?php if ($addr['is_default']): ?><span class="badge bg-dark ms-1">Default</span><?php endif; ?>
            <p class="mb-0"><?= htmlspecialchars($addr['address_line1'] . ', ' . $addr['city']) ?></p>
            <?php if ($addr['delivery_instructions']): ?>
            <small class="text-muted"><?= htmlspecialchars($addr['delivery_instructions']) ?></small>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Add Address Modal -->
<div class="modal fade" id="addAddrModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST">
        <input type="hidden" name="action" value="add_address">
        <div class="modal-header">
          <h5 class="modal-title">Add New Address</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Address Type</label>
            <select name="address_type" class="form-select">
              <option value="home">Home</option>
              <option value="work">Work</option>
              <option value="other">Other</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Street Address <span class="text-danger">*</span></label>
            <input type="text" name="address_line1" class="form-control" required placeholder="Street, Building, Area">
          </div>
          <div class="mb-3">
            <label class="form-label">City <span class="text-danger">*</span></label>
            <input type="text" name="city" class="form-control" required placeholder="Addis Ababa">
          </div>
          <div class="mb-3">
            <label class="form-label">Delivery Instructions</label>
            <input type="text" name="delivery_instructions" class="form-control" placeholder="Gate code, floor…">
          </div>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="is_default" id="isDefault">
            <label class="form-check-label" for="isDefault">Set as default address</label>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-dark">Add Address</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
