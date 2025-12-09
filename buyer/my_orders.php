<?php
/**
 * My Orders Page
 * Halaman daftar pesanan buyer dengan sistem escrow
 */

require_once '../config/database.php';

if (!isLoggedIn()) {
    setFlashMessage('error', 'Silakan login terlebih dahulu.');
    redirect('../auth/login.php');
}

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$pdo = getDBConnection();
$buyer_id = $_SESSION['user_id'];

// Handle confirm received
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_received'])) {
    if (validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $order_id = (int)$_POST['order_id'];

        // Verify order belongs to buyer and is shipped
        $stmt = $pdo->prepare("
            SELECT * FROM orders
            WHERE id = ? AND buyer_id = ? AND status = 'shipped'
        ");
        $stmt->execute([$order_id, $buyer_id]);
        $order = $stmt->fetch();

        if ($order) {
            $stmt = $pdo->prepare("
                UPDATE orders
                SET status = 'delivered',
                    received_date = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$order_id]);
            setFlashMessage('success', 'Pesanan dikonfirmasi diterima! Dana akan segera direlease ke seller.');
        }
    }
    redirect('my_orders.php');
}

// Pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 10;
$offset = ($page - 1) * $perPage;

// Filter
$statusFilter = $_GET['status'] ?? '';

$whereConditions = ["buyer_id = ?"];
$params = [$buyer_id];

if (!empty($statusFilter)) {
    $whereConditions[] = "status = ?";
    $params[] = $statusFilter;
}

$whereClause = implode(' AND ', $whereConditions);

// Count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE $whereClause");
$stmt->execute($params);
$totalOrders = $stmt->fetchColumn();
$totalPages = ceil($totalOrders / $perPage);

// Get orders
$stmt = $pdo->prepare("
    SELECT * FROM orders
    WHERE $whereClause
    ORDER BY created_at DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$orders = $stmt->fetchAll();

$cartCount = array_sum(array_column($_SESSION['cart'], 'qty'));
$flash = getFlashMessage();

// Status config
$statusOptions = [
    'waiting_payment' => ['label' => 'Menunggu Pembayaran', 'class' => 'bg-warning text-dark', 'icon' => 'clock'],
    'paid' => ['label' => 'Menunggu Verifikasi', 'class' => 'bg-info', 'icon' => 'hourglass-split'],
    'processing' => ['label' => 'Diproses', 'class' => 'bg-primary', 'icon' => 'gear'],
    'shipped' => ['label' => 'Dikirim', 'class' => 'bg-info', 'icon' => 'truck'],
    'delivered' => ['label' => 'Diterima', 'class' => 'bg-success', 'icon' => 'box-seam'],
    'completed' => ['label' => 'Selesai', 'class' => 'bg-success', 'icon' => 'check-circle'],
    'cancelled' => ['label' => 'Dibatalkan', 'class' => 'bg-danger', 'icon' => 'x-circle'],
    'refunded' => ['label' => 'Refund', 'class' => 'bg-danger', 'icon' => 'arrow-counterclockwise']
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan Saya - Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        @media (max-width: 575.98px) {
            .order-item-img {
                width: 40px;
                height: 40px;
            }
            .escrow-progress + div span {
                font-size: 8px !important;
            }
            .card-header .badge {
                font-size: 0.7rem !important;
            }
        }
    </style>
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top">
        <div class="container">
            <a class="navbar-brand" href="index.php"><i class="bi bi-shop"></i> Marketplace</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item"><a class="nav-link" href="index.php"><i class="bi bi-house"></i> Home</a></li>
                    <li class="nav-item"><a class="nav-link active" href="my_orders.php"><i class="bi bi-bag"></i> Pesanan Saya</a></li>
                </ul>
                <ul class="navbar-nav">
                    <li class="nav-item me-3">
                        <a class="nav-link position-relative" href="cart.php">
                            <i class="bi bi-cart3 fs-5"></i>
                            <?php if ($cartCount > 0): ?>
                                <span class="badge bg-danger cart-badge"><?= $cartCount ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                            <i class="bi bi-person-circle"></i> <?= e($_SESSION['full_name']) ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <?php if ($_SESSION['role'] === 'seller'): ?>
                                <li><a class="dropdown-item" href="../seller/dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard Seller</a></li>
                            <?php endif; ?>
                            <li><a class="dropdown-item" href="my_orders.php"><i class="bi bi-bag"></i> Pesanan Saya</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="../auth/logout.php"><i class="bi bi-box-arrow-left"></i> Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="mb-0"><i class="bi bi-bag"></i> Pesanan Saya</h2>
                <small class="text-muted">Total: <?= $totalOrders ?> pesanan</small>
            </div>
            <a href="index.php" class="btn btn-primary"><i class="bi bi-shop"></i> Belanja Lagi</a>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Filter -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-center">
                    <div class="col-auto"><label class="form-label mb-0">Filter Status:</label></div>
                    <div class="col-md-3">
                        <select class="form-select" name="status" onchange="this.form.submit()">
                            <option value="">Semua Status</option>
                            <?php foreach ($statusOptions as $key => $opt): ?>
                                <option value="<?= $key ?>" <?= $statusFilter === $key ? 'selected' : '' ?>><?= $opt['label'] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($statusFilter): ?>
                        <div class="col-auto"><a href="my_orders.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-x"></i> Reset</a></div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <?php if (empty($orders)): ?>
            <div class="card">
                <div class="card-body text-center py-5">
                    <i class="bi bi-bag-x text-muted" style="font-size: 4rem;"></i>
                    <h4 class="mt-3">Belum Ada Pesanan</h4>
                    <p class="text-muted">Anda belum memiliki pesanan. Mulai belanja sekarang!</p>
                    <a href="index.php" class="btn btn-primary"><i class="bi bi-shop"></i> Mulai Belanja</a>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($orders as $order): ?>
                <?php
                $stmt = $pdo->prepare("
                    SELECT oi.*, p.name, p.image, u.full_name as seller_name
                    FROM order_items oi
                    JOIN products p ON oi.product_id = p.id
                    JOIN users u ON p.seller_id = u.id
                    WHERE oi.order_id = ?
                ");
                $stmt->execute([$order['id']]);
                $orderItems = $stmt->fetchAll();

                // Escrow progress
                $escrowSteps = [
                    'waiting_payment' => 1,
                    'paid' => 2,
                    'processing' => 3,
                    'shipped' => 4,
                    'delivered' => 5,
                    'completed' => 6
                ];
                $currentStep = $escrowSteps[$order['status']] ?? 0;
                $progressPercent = ($currentStep / 6) * 100;
                ?>
                <div class="card order-card shadow-sm mb-3">
                    <div class="card-header bg-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <strong><?= e($order['order_number']) ?></strong>
                                <br><small class="text-muted"><i class="bi bi-calendar"></i> <?= date('d M Y, H:i', strtotime($order['created_at'])) ?></small>
                            </div>
                            <span class="badge <?= $statusOptions[$order['status']]['class'] ?? 'bg-secondary' ?> fs-6">
                                <i class="bi bi-<?= $statusOptions[$order['status']]['icon'] ?? 'circle' ?>"></i>
                                <?= $statusOptions[$order['status']]['label'] ?? ucfirst($order['status']) ?>
                            </span>
                        </div>

                        <!-- Escrow Progress -->
                        <?php if (!in_array($order['status'], ['cancelled', 'refunded'])): ?>
                            <div class="mt-3">
                                <div class="progress escrow-progress">
                                    <div class="progress-bar bg-success" style="width: <?= $progressPercent ?>%"></div>
                                </div>
                                <div class="d-flex justify-content-between mt-1" style="font-size: 10px;">
                                    <span class="<?= $currentStep >= 1 ? 'text-success' : 'text-muted' ?>">Bayar</span>
                                    <span class="<?= $currentStep >= 2 ? 'text-success' : 'text-muted' ?>">Verifikasi</span>
                                    <span class="<?= $currentStep >= 3 ? 'text-success' : 'text-muted' ?>">Proses</span>
                                    <span class="<?= $currentStep >= 4 ? 'text-success' : 'text-muted' ?>">Kirim</span>
                                    <span class="<?= $currentStep >= 5 ? 'text-success' : 'text-muted' ?>">Terima</span>
                                    <span class="<?= $currentStep >= 6 ? 'text-success' : 'text-muted' ?>">Selesai</span>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="card-body">
                        <?php foreach ($orderItems as $item): ?>
                            <div class="d-flex mb-2 pb-2 <?= $item !== end($orderItems) ? 'border-bottom' : '' ?>">
                                <?php if ($item['image'] && file_exists('../assets/uploads/' . $item['image'])): ?>
                                    <img src="../assets/uploads/<?= e($item['image']) ?>" class="order-item-img me-3">
                                <?php else: ?>
                                    <div class="order-item-img bg-light d-flex align-items-center justify-content-center me-3">
                                        <i class="bi bi-image text-muted"></i>
                                    </div>
                                <?php endif; ?>
                                <div class="flex-grow-1">
                                    <strong><?= e($item['name']) ?></strong><br>
                                    <small class="text-muted">Seller: <?= e($item['seller_name']) ?> &bull; <?= $item['quantity'] ?> x <?= formatRupiah($item['price']) ?></small>
                                </div>
                                <div class="text-end"><strong><?= formatRupiah($item['subtotal']) ?></strong></div>
                            </div>
                        <?php endforeach; ?>

                        <!-- Action Alerts -->
                        <?php if ($order['status'] === 'waiting_payment'): ?>
                            <div class="alert alert-warning mb-0 mt-3">
                                <i class="bi bi-exclamation-triangle"></i>
                                <strong>Menunggu Pembayaran</strong> - Segera upload bukti transfer.
                                <a href="payment.php?order_id=<?= $order['id'] ?>" class="btn btn-warning btn-sm ms-2">
                                    <i class="bi bi-upload"></i> Upload Bukti
                                </a>
                            </div>
                        <?php elseif ($order['status'] === 'paid'): ?>
                            <div class="alert alert-info mb-0 mt-3">
                                <i class="bi bi-hourglass-split"></i>
                                <strong>Menunggu Verifikasi</strong> - Admin sedang memverifikasi pembayaran Anda.
                            </div>
                        <?php elseif ($order['status'] === 'processing'): ?>
                            <div class="alert alert-primary mb-0 mt-3">
                                <i class="bi bi-safe"></i>
                                <strong>Dana Ditahan (Escrow)</strong> - Seller sedang memproses pesanan Anda.
                            </div>
                        <?php elseif ($order['status'] === 'shipped'): ?>
                            <div class="alert alert-info mb-0 mt-3">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <i class="bi bi-truck"></i>
                                        <strong>Pesanan Dikirim</strong>
                                        <?php if ($order['tracking_number']): ?>
                                            <br><small>No. Resi: <strong><?= e($order['tracking_number']) ?></strong></small>
                                        <?php endif; ?>
                                    </div>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Konfirmasi bahwa Anda sudah menerima barang?')">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                        <button type="submit" name="confirm_received" class="btn btn-success">
                                            <i class="bi bi-check-circle"></i> Konfirmasi Terima
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php elseif ($order['status'] === 'delivered'): ?>
                            <div class="alert alert-success mb-0 mt-3">
                                <i class="bi bi-check-circle"></i>
                                <strong>Barang Diterima</strong> - Menunggu admin release dana ke seller.
                            </div>
                        <?php elseif ($order['status'] === 'completed'): ?>
                            <div class="alert alert-success mb-0 mt-3">
                                <i class="bi bi-trophy"></i>
                                <strong>Transaksi Selesai</strong> - Terima kasih telah berbelanja!
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="card-footer bg-white d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-muted">Total:</span>
                            <strong class="text-success fs-5 ms-2"><?= formatRupiah($order['total_amount']) ?></strong>
                        </div>
                        <div>
                            <?php if ($order['status'] === 'waiting_payment'): ?>
                                <a href="payment.php?order_id=<?= $order['id'] ?>" class="btn btn-warning btn-sm">
                                    <i class="bi bi-credit-card"></i> Bayar
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <nav class="mt-4">
                    <ul class="pagination justify-content-center">
                        <?php
                        $queryParams = $_GET;
                        unset($queryParams['page']);
                        $queryString = http_build_query($queryParams);
                        ?>
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $page - 1 ?><?= $queryString ? '&' . $queryString : '' ?>">&laquo;</a>
                        </li>
                        <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?><?= $queryString ? '&' . $queryString : '' ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $page + 1 ?><?= $queryString ? '&' . $queryString : '' ?>">&raquo;</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <footer class="bg-dark text-white py-4 mt-5">
        <div class="container text-center">
            <p class="mb-0">&copy; <?= date('Y') ?> Marketplace UAS. All rights reserved.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
