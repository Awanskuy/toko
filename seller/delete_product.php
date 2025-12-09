<?php
/**
 * Delete Product
 * Soft delete produk (set status = inactive)
 */

require_once '../config/database.php';

// Check login & role
if (!isLoggedIn() || !hasRole('seller')) {
    setFlashMessage('error', 'Akses ditolak. Silakan login sebagai seller.');
    redirect('../auth/login.php');
}

// Only accept POST request for delete action
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    setFlashMessage('error', 'Method tidak valid.');
    redirect('manage_products.php');
}

// Validate CSRF token
if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
    setFlashMessage('error', 'Invalid CSRF token. Silakan refresh halaman.');
    redirect('manage_products.php');
}

$pdo = getDBConnection();
$seller_id = $_SESSION['user_id'];

// Get product ID
$product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
$action = $_POST['action'] ?? 'delete';

if (!$product_id) {
    setFlashMessage('error', 'ID produk tidak valid.');
    redirect('manage_products.php');
}

// Verify product ownership
$stmt = $pdo->prepare("SELECT id, name, status FROM products WHERE id = ? AND seller_id = ?");
$stmt->execute([$product_id, $seller_id]);
$product = $stmt->fetch();

if (!$product) {
    setFlashMessage('error', 'Produk tidak ditemukan atau bukan milik Anda.');
    redirect('manage_products.php');
}

try {
    if ($action === 'reactivate') {
        // Reactivate product
        $stmt = $pdo->prepare("UPDATE products SET status = 'active' WHERE id = ? AND seller_id = ?");
        $stmt->execute([$product_id, $seller_id]);
        setFlashMessage('success', 'Produk "' . $product['name'] . '" berhasil diaktifkan kembali.');
    } else {
        // Soft delete: Update status to inactive
        $stmt = $pdo->prepare("UPDATE products SET status = 'inactive' WHERE id = ? AND seller_id = ?");
        $stmt->execute([$product_id, $seller_id]);
        setFlashMessage('success', 'Produk "' . $product['name'] . '" berhasil dinonaktifkan.');
    }

} catch (PDOException $e) {
    setFlashMessage('error', 'Gagal memproses produk. Silakan coba lagi.');
}

redirect('manage_products.php');
