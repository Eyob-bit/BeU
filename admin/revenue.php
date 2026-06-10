<?php
include "../auth/auth_check.php";
include "../auth/admin_guard.php";
include "../includes/db.php";

$res = mysqli_query($conn, "
    SELECT merchants.store_name AS name, SUM(orders.total) AS revenue
    FROM orders
    JOIN merchants ON orders.merchant_id = merchants.merchant_id
    GROUP BY merchants.merchant_id
");
?>

<h2>💰 Revenue Report</h2>

<?php while ($r = mysqli_fetch_assoc($res)): ?>
    <div>
        <?= $r['name'] ?> → <b><?= $r['revenue'] ?> ETB</b>
    </div>
<?php endwhile; ?>
