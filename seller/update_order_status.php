<?php
/**
 * Update Order Status
 * Endpoint untuk update status pesanan
 */

require_once '../config/database.php';

// Check login & role
if (!isLoggedIn() || !hasRole('seller')) {
    setFlashMessage('error', 'Akses ditolak. Silakan login sebagai seller.');
    redirect('../auth/login.php');
}

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    setFlashMessage('error', 'Method tidak diizinkan.');
    redirect('orders.php');
}

// CSRF validation
if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
    setFlashMessage('error', 'Invalid CSRF token. Silakan coba lagi.');
    redirect('orders.php');
}

$pdo = getDBConnection();
$seller_id = $_SESSION['user_id'];

// Get form data
$order_id = isset($_POST['order_id']) ? (int)$_POST['order_id'] : 0;
$new_status = $_POST['status'] ?? '';

// Validate order ID
if (!$order_id) {
    setFlashMessage('error', 'ID pesanan tidak valid.');
    redirect('orders.php');
}

// Validate status
$validStatuses = ['pending', 'paid', 'processing', 'shipped', 'completed', 'cancelled'];
if (!in_array($new_status, $validStatuses)) {
    setFlashMessage('error', 'Status tidak valid.');
    redirect("order_detail.php?id=$order_id");
}

// Verify order contains seller's products
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = ? AND p.seller_id = ?
");
$stmt->execute([$order_id, $seller_id]);
if ($stmt->fetchColumn() == 0) {
    setFlashMessage('error', 'Pesanan tidak ditemukan atau tidak mengandung produk Anda.');
    redirect('orders.php');
}

// Get current order status
$stmt = $pdo->prepare("SELECT status FROM orders WHERE id = ?");
$stmt->execute([$order_id]);
$order = $stmt->fetch();

if (!$order) {
    setFlashMessage('error', 'Pesanan tidak ditemukan.');
    redirect('orders.php');
}

// Define allowed transitions
$allowedTransitions = [
    'pending' => ['paid', 'cancelled'],
    'paid' => ['processing', 'cancelled'],
    'processing' => ['shipped'],
    'shipped' => ['completed'],
    'completed' => [],
    'cancelled' => []
];

// Check if transition is allowed
if (!in_array($new_status, $allowedTransitions[$order['status']] ?? [])) {
    setFlashMessage('error', 'Perubahan status dari "' . $order['status'] . '" ke "' . $new_status . '" tidak diizinkan.');
    redirect("order_detail.php?id=$order_id");
}

try {
    // Update order status
    $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
    $stmt->execute([$new_status, $order_id]);

    setFlashMessage('success', 'Status pesanan berhasil diupdate menjadi "' . ucfirst($new_status) . '".');

} catch (PDOException $e) {
    setFlashMessage('error', 'Gagal mengupdate status. Silakan coba lagi.');
}

redirect("order_detail.php?id=$order_id");
