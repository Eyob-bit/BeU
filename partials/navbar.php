<?php
/**
 * Shared Navbar - BeU Delivery
 * Used by user-facing pages
 */
if (session_status() === PHP_SESSION_NONE) session_start();

$cart_count = 0;
$user_name  = $_SESSION['user_name'] ?? 'Account';

// Get real cart count from DB if user is logged in
if (!empty($_SESSION['user_id']) && isset($conn)) {
    $nav_user_id = $_SESSION['user_id'];
    $cq = mysqli_prepare($conn, "SELECT COALESCE(SUM(quantity), 0) as cnt FROM cart_items WHERE user_id = ?");
    mysqli_stmt_bind_param($cq, 'i', $nav_user_id);
    mysqli_stmt_execute($cq);
    $cr = mysqli_fetch_assoc(mysqli_stmt_get_result($cq));
    $cart_count = (int)($cr['cnt'] ?? 0);
}
?>
<nav class="navbar navbar-expand-lg sticky-top" style="background:#000;">
  <div class="container">
    <a class="navbar-brand text-white fw-bold fs-4" href="home.php">
      <i class="bi bi-basket3 me-2" style="color:#06C167;"></i>BeU Delivery
    </a>

    <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
            style="filter:invert(1);">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="mainNav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item">
          <a class="nav-link text-white-50" href="home.php">
            <i class="bi bi-house-door me-1"></i>Home
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link text-white-50" href="orders.php">
            <i class="bi bi-receipt me-1"></i>Orders
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link text-white-50" href="favorites.php">
            <i class="bi bi-heart me-1"></i>Favorites
          </a>
        </li>
      </ul>

      <ul class="navbar-nav ms-auto align-items-center gap-2">
        <li class="nav-item">
          <a class="nav-link text-white position-relative" href="cart.php">
            <i class="bi bi-cart3 fs-5"></i>
            <?php if ($cart_count > 0): ?>
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill"
                  style="background:#06C167; font-size:.7rem;">
              <?= $cart_count ?>
            </span>
            <?php endif; ?>
          </a>
        </li>
        <li class="nav-item dropdown">
          <a class="nav-link text-white dropdown-toggle d-flex align-items-center gap-2" href="#"
             role="button" data-bs-toggle="dropdown">
            <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-secondary"
                  style="width:32px;height:32px;font-size:.9rem;">
              <?= strtoupper(substr($user_name, 0, 1)) ?>
            </span>
            <?= htmlspecialchars(explode(' ', $user_name)[0]) ?>
          </a>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person me-2"></i>Profile</a></li>
            <li><a class="dropdown-item" href="orders.php"><i class="bi bi-receipt me-2"></i>My Orders</a></li>
            <li><a class="dropdown-item" href="favorites.php"><i class="bi bi-heart me-2"></i>Favorites</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="../merchant/getStarted.php">
              <i class="bi bi-shop me-2"></i>Add Your Restaurant
            </a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item text-danger" href="../auth/logout.php">
              <i class="bi bi-box-arrow-right me-2"></i>Logout
            </a></li>
          </ul>
        </li>
      </ul>
    </div>
  </div>
</nav>
