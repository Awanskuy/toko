<?php
/**
 * Seller Dashboard
 * Dashboard utama untuk seller dengan statistik
 */

require_once '../config/database.php';

// Check login & role
if (!isLoggedIn() || !hasRole('seller')) {
    setFlashMessage('error', 'Akses ditolak. Silakan login sebagai seller.');
    redirect('../auth/login.php');
}

$pdo = getDBConnection();
$seller_id = $_SESSION['user_id'];

// Get statistics
// Total active products
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM products WHERE seller_id = ? AND status = 'active'");
$stmt->execute([$seller_id]);
$totalProducts = $stmt->fetch()['total'];

// Total orders (products sold)
$stmt = $pdo->prepare("
    SELECT COUNT(DISTINCT o.id) as total
    FROM orders o
    JOIN order_items oi ON o.id = oi.order_id
    JOIN products p ON oi.product_id = p.id
    WHERE p.seller_id = ?
");
$stmt->execute([$seller_id]);
$totalOrders = $stmt->fetch()['total'];

// Revenue this month
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(oi.subtotal), 0) as revenue
    FROM order_items oi
    JOIN orders o ON oi.order_id = o.id
    JOIN products p ON oi.product_id = p.id
    WHERE p.seller_id = ?
    AND MONTH(o.created_at) = MONTH(CURRENT_DATE())
    AND YEAR(o.created_at) = YEAR(CURRENT_DATE())
    AND o.status NOT IN ('cancelled')
");
$stmt->execute([$seller_id]);
$monthlyRevenue = $stmt->fetch()['revenue'];

// Pending orders count
$stmt = $pdo->prepare("
    SELECT COUNT(DISTINCT o.id) as total
    FROM orders o
    JOIN order_items oi ON o.id = oi.order_id
    JOIN products p ON oi.product_id = p.id
    WHERE p.seller_id = ? AND o.status IN ('pending', 'paid')
");
$stmt->execute([$seller_id]);
$pendingOrders = $stmt->fetch()['total'];

// Recent orders (last 5)
$stmt = $pdo->prepare("
    SELECT DISTINCT o.*, u.full_name as buyer_name
    FROM orders o
    JOIN order_items oi ON o.id = oi.order_id
    JOIN products p ON oi.product_id = p.id
    JOIN users u ON o.buyer_id = u.id
    WHERE p.seller_id = ?
    ORDER BY o.created_at DESC
    LIMIT 5
");
$stmt->execute([$seller_id]);
$recentOrders = $stmt->fetchAll();

// Low stock products (stock < 10)
$stmt = $pdo->prepare("
    SELECT * FROM products
    WHERE seller_id = ? AND status = 'active' AND stock < 10
    ORDER BY stock ASC
    LIMIT 5
");
$stmt->execute([$seller_id]);
$lowStockProducts = $stmt->fetchAll();

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Seller - Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .sidebar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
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
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 px-0 sidebar" id="sidebar">
                <div class="p-3 text-white">
                    <h4><i class="bi bi-shop"></i> Marketplace</h4>
                    <small>Seller Panel</small>
                </div>
                <hr class="text-white-50 mx-3">
                <nav class="nav flex-column">
                    <a class="nav-link active" href="dashboard.php">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                    <a class="nav-link" href="manage_products.php">
                        <i class="bi bi-box-seam"></i> Kelola Produk
                    </a>
                    <a class="nav-link" href="add_product.php">
                        <i class="bi bi-plus-circle"></i> Tambah Produk
                    </a>
                    <a class="nav-link" href="orders.php">
                        <i class="bi bi-bag-check"></i> Pesanan
                        <?php if ($pendingOrders > 0): ?>
                            <span class="badge bg-danger ms-2"><?= $pendingOrders ?></span>
                        <?php endif; ?>
                    </a>
                    <hr class="text-white-50 mx-3">
                    <a class="nav-link" href="../auth/logout.php">
                        <i class="bi bi-box-arrow-left"></i> Logout
                    </a>
                </nav>
            </div>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 p-4">
                <!-- Header -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h4 class="mb-0">Dashboard</h4>
                        <small class="text-muted">Selamat datang, <?= e($_SESSION['full_name']) ?>!</small>
                    </div>
                    <a href="add_product.php" class="btn btn-primary">
                        <i class="bi bi-plus-lg"></i> Tambah Produk Baru
                    </a>
                </div>

                <?php if ($flash): ?>
                    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">
                        <?= e($flash['message']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Stats Cards -->
                <div class="row mb-4">
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card shadow-sm">
                            <div class="card-body d-flex align-items-center">
                                <div class="stat-icon bg-primary bg-opacity-10 text-primary me-3">
                                    <i class="bi bi-box-seam"></i>
                                </div>
                                <div>
                                    <h3 class="mb-0"><?= $totalProducts ?></h3>
                                    <small class="text-muted">Total Produk</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card shadow-sm">
                            <div class="card-body d-flex align-items-center">
                                <div class="stat-icon bg-success bg-opacity-10 text-success me-3">
                                    <i class="bi bi-bag-check"></i>
                                </div>
                                <div>
                                    <h3 class="mb-0"><?= $totalOrders ?></h3>
                                    <small class="text-muted">Total Pesanan</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card shadow-sm">
                            <div class="card-body d-flex align-items-center">
                                <div class="stat-icon bg-warning bg-opacity-10 text-warning me-3">
                                    <i class="bi bi-cash-stack"></i>
                                </div>
                                <div>
                                    <h3 class="mb-0"><?= formatRupiah($monthlyRevenue) ?></h3>
                                    <small class="text-muted">Revenue Bulan Ini</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card shadow-sm">
                            <div class="card-body d-flex align-items-center">
                                <div class="stat-icon bg-danger bg-opacity-10 text-danger me-3">
                                    <i class="bi bi-clock-history"></i>
                                </div>
                                <div>
                                    <h3 class="mb-0"><?= $pendingOrders ?></h3>
                                    <small class="text-muted">Pesanan Pending</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <!-- Recent Orders -->
                    <div class="col-lg-8 mb-4">
                        <div class="card shadow-sm">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">Pesanan Terbaru</h5>
                                <a href="orders.php" class="btn btn-sm btn-outline-primary">Lihat Semua</a>
                            </div>
                            <div class="card-body p-0">
                                <?php if (empty($recentOrders)): ?>
                                    <div class="text-center py-5 text-muted">
                                        <i class="bi bi-inbox fs-1"></i>
                                        <p class="mt-2">Belum ada pesanan</p>
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Order #</th>
                                                    <th>Buyer</th>
                                                    <th>Total</th>
                                                    <th>Status</th>
                                                    <th>Tanggal</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($recentOrders as $order): ?>
                                                    <tr>
                                                        <td>
                                                            <a href="order_detail.php?id=<?= $order['id'] ?>" class="text-decoration-none">
                                                                <?= e($order['order_number']) ?>
                                                            </a>
                                                        </td>
                                                        <td><?= e($order['buyer_name']) ?></td>
                                                        <td><?= formatRupiah($order['total_amount']) ?></td>
                                                        <td>
                                                            <?php
                                                            $statusClass = [
                                                                'pending' => 'bg-warning',
                                                                'paid' => 'bg-info',
                                                                'processing' => 'bg-primary',
                                                                'shipped' => 'bg-info',
                                                                'completed' => 'bg-success',
                                                                'cancelled' => 'bg-danger'
                                                            ];
                                                            ?>
                                                            <span class="badge <?= $statusClass[$order['status']] ?? 'bg-secondary' ?>">
                                                                <?= ucfirst($order['status']) ?>
                                                            </span>
                                                        </td>
                                                        <td><?= date('d/m/Y', strtotime($order['created_at'])) ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Low Stock Products -->
                    <div class="col-lg-4 mb-4">
                        <div class="card shadow-sm">
                            <div class="card-header bg-white">
                                <h5 class="mb-0"><i class="bi bi-exclamation-triangle text-warning"></i> Stok Menipis</h5>
                            </div>
                            <div class="card-body p-0">
                                <?php if (empty($lowStockProducts)): ?>
                                    <div class="text-center py-4 text-muted">
                                        <i class="bi bi-check-circle fs-3 text-success"></i>
                                        <p class="mt-2 mb-0">Semua stok aman</p>
                                    </div>
                                <?php else: ?>
                                    <ul class="list-group list-group-flush">
                                        <?php foreach ($lowStockProducts as $product): ?>
                                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                                <div>
                                                    <strong><?= e($product['name']) ?></strong>
                                                    <br>
                                                    <small class="text-muted"><?= formatRupiah($product['price']) ?></small>
                                                </div>
                                                <span class="badge bg-danger rounded-pill"><?= $product['stock'] ?></span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Quick Actions -->
                        <div class="card shadow-sm mt-3">
                            <div class="card-header bg-white">
                                <h5 class="mb-0">Quick Actions</h5>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <a href="add_product.php" class="btn btn-outline-primary">
                                        <i class="bi bi-plus-circle"></i> Tambah Produk
                                    </a>
                                    <a href="manage_products.php" class="btn btn-outline-secondary">
                                        <i class="bi bi-pencil-square"></i> Edit Produk
                                    </a>
                                    <a href="orders.php" class="btn btn-outline-success">
                                        <i class="bi bi-bag-check"></i> Lihat Pesanan
                                    </a>
                                </div>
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
