<?php
/**
 * Upload Store Images – Merchant
 */
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !isset($_SESSION['merchant_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit();
}

require_once "../../includes/db.php";

$merchant_id = $_SESSION['merchant_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['store_images']['name'][0])) {
    echo json_encode(['success' => false, 'message' => 'No files received']);
    exit();
}

$upload_dir = __DIR__ . '/../../uploads/store_images/';
if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

$allowed = defined('ALLOWED_IMAGE_TYPES') ? ALLOWED_IMAGE_TYPES : ['image/jpeg','image/png','image/jpg','image/gif','image/webp'];
$max_size = defined('MAX_FILE_SIZE') ? MAX_FILE_SIZE : 5242880;
$uploaded = []; $errors = [];

// Get current max display_order
$oq = mysqli_prepare($conn, "SELECT COALESCE(MAX(display_order), 0) as max_ord FROM store_images WHERE merchant_id = ?");
mysqli_stmt_bind_param($oq, 'i', $merchant_id);
mysqli_stmt_execute($oq);
$display_order = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($oq))['max_ord'] ?? 0);

foreach ($_FILES['store_images']['name'] as $i => $name) {
    if ($_FILES['store_images']['error'][$i] !== UPLOAD_ERR_OK) {
        $errors[] = "$name: upload error " . $_FILES['store_images']['error'][$i];
        continue;
    }
    $type = mime_content_type($_FILES['store_images']['tmp_name'][$i]);
    if (!in_array($type, $allowed)) {
        $errors[] = "$name: invalid type ($type)";
        continue;
    }
    if ($_FILES['store_images']['size'][$i] > $max_size) {
        $errors[] = "$name: file too large";
        continue;
    }
    $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $safe_name = 'store_' . $merchant_id . '_' . time() . '_' . $i . '.' . $ext;
    $dest = $upload_dir . $safe_name;

    if (move_uploaded_file($_FILES['store_images']['tmp_name'][$i], $dest)) {
        $rel = 'uploads/store_images/' . $safe_name;
        $display_order++;
        $ins  = mysqli_prepare($conn, "INSERT INTO store_images (merchant_id, image_path, display_order) VALUES (?, ?, ?)");
        mysqli_stmt_bind_param($ins, 'isi', $merchant_id, $rel, $display_order);
        if (mysqli_stmt_execute($ins)) {
            $uploaded[] = $rel;
        } else {
            unlink($dest);
            $errors[] = "$name: DB error – " . mysqli_error($conn);
        }
    } else {
        $errors[] = "$name: move_uploaded_file failed";
    }
}

if (!empty($uploaded)) {
    echo json_encode([
        'success'  => true,
        'message'  => count($uploaded) . ' image(s) uploaded',
        'uploaded' => $uploaded,
        'errors'   => $errors,
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'No images uploaded', 'errors' => $errors]);
}
