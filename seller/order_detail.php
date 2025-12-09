<?php
/**
 * Order Detail Page - Seller
 * Dengan fitur kirim barang dan input resi
 */

require_once '../config/database.php';

if (!isLoggedIn() || !hasRole('seller')) {
    setFlashMessage('error', 'Akses ditolak.');
    redirect('../auth/login.php');
}

$pdo = getDBConnection();
$seller_id = $_SESSION['user_id'];
$order_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$order_id) {
    setFlashMessage('error', 'ID pesanan tidak valid.');
    redirect('orders.php');
}

// Verify order contains seller's products
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = ? AND p.seller_id = ?
");
$stmt->execute([$order_id, $seller_id]);
if ($stmt->fetchColumn() == 0) {
    setFlashMessage('error', 'Pesanan tidak ditemukan.');
    redirect('orders.php');
}

// Handle ship order
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ship_order'])) {
    if (validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $tracking_number = trim($_POST['tracking_number'] ?? '');

        if (empty($tracking_number)) {
            setFlashMessage('error', 'Nomor resi wajib diisi.');
        } else {
            $stmt = $pdo->prepare("
                UPDATE orders
                SET status = 'shipped',
                    tracking_number = ?,
                    shipped_date = NOW()
                WHERE id = ? AND status = 'processing'
            ");
            $stmt->execute([$tracking_number, $order_id]);

            if ($stmt->rowCount() > 0) {
                setFlashMessage('success', 'Pesanan berhasil dikirim! No. Resi: ' . $tracking_number);
            }
        }
    }
    redirect("order_detail.php?id=$order_id");
}

// Get order
$stmt = $pdo->prepare("
    SELECT o.*, u.full_name as buyer_name, u.email as buyer_email, u.phone as buyer_phone
    FROM orders o
    JOIN users u ON o.buyer_id = u.id
    WHERE o.id = ?
");
$stmt->execute([$order_id]);
$order = $stmt->fetch();

if (!$order) {
    setFlashMessage('error', 'Pesanan tidak ditemukan.');
    redirect('orders.php');
}

// Get order items
$stmt = $pdo->prepare("
    SELECT oi.*, p.name as product_name, p.image as product_image
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = ? AND p.seller_id = ?
");
$stmt->execute([$order_id, $seller_id]);
$orderItems = $stmt->fetchAll();

$sellerTotal = array_sum(array_column($orderItems, 'subtotal'));
$flash = getFlashMessage();

$statusOptions = [
    'waiting_payment' => ['label' => 'Menunggu Bayar', 'class' => 'bg-secondary'],
    'paid' => ['label' => 'Dibayar', 'class' => 'bg-warning text-dark'],
    'processing' => ['label' => 'Diproses', 'class' => 'bg-primary'],
    'shipped' => ['label' => 'Dikirim', 'class' => 'bg-info'],
    'delivered' => ['label' => 'Diterima', 'class' => 'bg-success'],
    'completed' => ['label' => 'Selesai', 'class' => 'bg-success'],
    'cancelled' => ['label' => 'Batal', 'class' => 'bg-danger'],
    'refunded' => ['label' => 'Refund', 'class' => 'bg-danger']
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pesanan - Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .sidebar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .product-img-detail { width: 60px; height: 60px; object-fit: cover; border-radius: 8px; }
    </style>
</head>
<body class="bg-light">
    <!-- Mobile Header -->
    <div class="mobile-header d-md-none bg-dark text-white p-3 d-flex justify-content-between align-items-center sticky-top">
        <h5 class="mb-0"><i class="bi bi-shop"></i> Marketplace</h5>
        <button class="btn btn-outline-light btn-sm sidebar-toggle" onclick="toggleSidebar()">
            <i class="bi bi-list"></i>
        </button>
    </div>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" onclick="toggleSidebar()"></div>

    <div class="container-fluid">
        <div class="row">
            <div class="col-md-3 col-lg-2 px-0 sidebar" id="sidebar">
                <div class="p-3 text-white">
                    <h4><i class="bi bi-shop"></i> Marketplace</h4>
                    <small>Seller Panel</small>
                </div>
                <hr class="text-white-50 mx-3">
                <nav class="nav flex-column">
                    <a class="nav-link" href="dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
                    <a class="nav-link" href="manage_products.php"><i class="bi bi-box-seam"></i> Kelola Produk</a>
                    <a class="nav-link" href="add_product.php"><i class="bi bi-plus-circle"></i> Tambah Produk</a>
                    <a class="nav-link active" href="orders.php"><i class="bi bi-bag-check"></i> Pesanan</a>
                    <hr class="text-white-50 mx-3">
                    <a class="nav-link" href="../auth/logout.php"><i class="bi bi-box-arrow-left"></i> Logout</a>
                </nav>
            </div>

            <div class="col-md-9 col-lg-10 p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h4 class="mb-0">Detail Pesanan</h4>
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb mb-0">
                                <li class="breadcrumb-item"><a href="orders.php">Pesanan</a></li>
                                <li class="breadcrumb-item active"><?= e($order['order_number']) ?></li>
                            </ol>
                        </nav>
                    </div>
                    <a href="orders.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
                </div>

                <?php if ($flash): ?>
                    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">
                        <?= e($flash['message']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Escrow Notice -->
                <div class="escrow-info p-4 mb-4">
                    <div class="row align-items-center">
                        <div class="col-md-1 text-center">
                            <i class="bi bi-shield-check" style="font-size: 2.5rem;"></i>
                        </div>
                        <div class="col-md-11">
                            <h5 class="mb-1"><i class="bi bi-lock"></i> Sistem Escrow Aktif</h5>
                            <p class="mb-0 opacity-75">
                                Dana dari buyer ditahan oleh sistem. Anda akan menerima pembayaran setelah buyer mengkonfirmasi terima barang.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-lg-8 mb-4">
                        <!-- Status -->
                        <div class="card info-card mb-4">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h5 class="mb-1">Status Pesanan</h5>
                                        <span class="badge <?= $statusOptions[$order['status']]['class'] ?? 'bg-secondary' ?> fs-6">
                                            <?= $statusOptions[$order['status']]['label'] ?? ucfirst($order['status']) ?>
                                        </span>
                                    </div>
                                    <div class="text-end">
                                        <small class="text-muted">Escrow</small><br>
                                        <span class="badge bg-<?= $order['escrow_status'] === 'holding' ? 'info' : ($order['escrow_status'] === 'released' ? 'success' : 'secondary') ?>">
                                            <?= ucfirst($order['escrow_status']) ?>
                                        </span>
                                    </div>
                                </div>

                                <!-- Status Messages -->
                                <?php if ($order['status'] === 'waiting_payment'): ?>
                                    <div class="alert alert-secondary mt-3 mb-0">
                                        <i class="bi bi-clock"></i> Menunggu buyer melakukan pembayaran.
                                    </div>
                                <?php elseif ($order['status'] === 'paid'): ?>
                                    <div class="alert alert-warning mt-3 mb-0">
                                        <i class="bi bi-hourglass-split"></i> Pembayaran sedang diverifikasi admin. Tunggu konfirmasi.
                                    </div>
                                <?php elseif ($order['status'] === 'processing'): ?>
                                    <div class="alert alert-primary mt-3 mb-0">
                                        <i class="bi bi-box-seam"></i> <strong>Siap Kirim!</strong> Dana sudah ditahan. Segera kirim barang dan input nomor resi.
                                    </div>
                                <?php elseif ($order['status'] === 'shipped'): ?>
                                    <div class="alert alert-info mt-3 mb-0">
                                        <i class="bi bi-truck"></i> Barang dalam pengiriman. No. Resi: <strong><?= e($order['tracking_number']) ?></strong>
                                        <br><small>Menunggu konfirmasi terima dari buyer.</small>
                                    </div>
                                <?php elseif ($order['status'] === 'delivered'): ?>
                                    <div class="alert alert-success mt-3 mb-0">
                                        <i class="bi bi-check-circle"></i> Buyer sudah konfirmasi terima barang. Dana akan segera direlease ke Anda.
                                    </div>
                                <?php elseif ($order['status'] === 'completed'): ?>
                                    <div class="alert alert-success mt-3 mb-0">
                                        <i class="bi bi-trophy"></i> <strong>Transaksi Selesai!</strong> Dana sudah direlease ke rekening Anda.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Ship Order Form -->
                        <?php if ($order['status'] === 'processing'): ?>
                            <div class="card info-card mb-4 border-primary">
                                <div class="card-header bg-primary text-white">
                                    <h5 class="mb-0"><i class="bi bi-truck"></i> Kirim Pesanan</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST">
                                        <?= csrfField() ?>
                                        <div class="mb-3">
                                            <label class="form-label">Nomor Resi / Tracking Number <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control form-control-lg" name="tracking_number"
                                                   required placeholder="Masukkan nomor resi pengiriman">
                                            <small class="text-muted">Contoh: JNE1234567890, SICEPAT-ABC123</small>
                                        </div>
                                        <button type="submit" name="ship_order" class="btn btn-primary btn-lg w-100">
                                            <i class="bi bi-send"></i> Konfirmasi Kirim
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Order Items -->
                        <div class="card info-card">
                            <div class="card-header bg-white">
                                <h5 class="mb-0">Item Pesanan</h5>
                            </div>
                            <div class="card-body p-0">
                                <table class="table align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Produk</th>
                                            <th class="text-center">Qty</th>
                                            <th class="text-end">Harga</th>
                                            <th class="text-end">Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($orderItems as $item): ?>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <?php if ($item['product_image'] && file_exists('../assets/uploads/' . $item['product_image'])): ?>
                                                            <img src="../assets/uploads/<?= e($item['product_image']) ?>" class="product-img me-3">
                                                        <?php endif; ?>
                                                        <strong><?= e($item['product_name']) ?></strong>
                                                    </div>
                                                </td>
                                                <td class="text-center"><?= $item['quantity'] ?></td>
                                                <td class="text-end"><?= formatRupiah($item['price']) ?></td>
                                                <td class="text-end"><?= formatRupiah($item['subtotal']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot class="table-light">
                                        <tr>
                                            <td colspan="3" class="text-end"><strong>Total:</strong></td>
                                            <td class="text-end"><strong class="text-success fs-5"><?= formatRupiah($sellerTotal) ?></strong></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <!-- Order Info -->
                        <div class="card info-card mb-4">
                            <div class="card-header bg-white"><h5 class="mb-0">Info Pesanan</h5></div>
                            <div class="card-body">
                                <table class="table table-borderless table-sm mb-0">
                                    <tr>
                                        <td class="text-muted">Order</td>
                                        <td class="text-end"><strong><?= e($order['order_number']) ?></strong></td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Tanggal</td>
                                        <td class="text-end"><?= date('d M Y, H:i', strtotime($order['created_at'])) ?></td>
                                    </tr>
                                    <?php if ($order['tracking_number']): ?>
                                        <tr>
                                            <td class="text-muted">No. Resi</td>
                                            <td class="text-end"><strong><?= e($order['tracking_number']) ?></strong></td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php if ($order['shipped_date']): ?>
                                        <tr>
                                            <td class="text-muted">Tgl Kirim</td>
                                            <td class="text-end"><?= date('d M Y', strtotime($order['shipped_date'])) ?></td>
                                        </tr>
                                    <?php endif; ?>
                                </table>
                            </div>
                        </div>

                        <!-- Buyer Info -->
                        <div class="card info-card mb-4">
                            <div class="card-header bg-white"><h5 class="mb-0">Info Pembeli</h5></div>
                            <div class="card-body">
                                <p class="mb-1"><strong><?= e($order['buyer_name']) ?></strong></p>
                                <p class="mb-1 text-muted"><i class="bi bi-envelope"></i> <?= e($order['buyer_email']) ?></p>
                                <?php if ($order['buyer_phone']): ?>
                                    <p class="mb-0 text-muted"><i class="bi bi-phone"></i> <?= e($order['buyer_phone']) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Shipping Address -->
                        <div class="card info-card">
                            <div class="card-header bg-white"><h5 class="mb-0">Alamat Pengiriman</h5></div>
                            <div class="card-body">
                                <p class="mb-0"><?= nl2br(e($order['shipping_address'])) ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('show');
            document.querySelector('.sidebar-overlay').classList.toggle('show');
        }
    </script>
</body>
</html>
