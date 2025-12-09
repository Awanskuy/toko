<?php
/**
 * Admin User Detail
 */

require_once '../config/database.php';

if (!isset($_SESSION['admin_id'])) {
    redirect('login.php');
}

$pdo = getDBConnection();
$user_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$user_id) {
    setFlashMessage('error', 'User tidak ditemukan.');
    redirect('users.php');
}

// Get user
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    setFlashMessage('error', 'User tidak ditemukan.');
    redirect('users.php');
}

// Get stats based on role
$userStats = [];

if ($user['role'] === 'seller') {
    // Products count
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE seller_id = ?");
    $stmt->execute([$user_id]);
    $userStats['products'] = $stmt->fetchColumn();

    // Total sales
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT o.id), COALESCE(SUM(oi.subtotal), 0)
        FROM orders o
        JOIN order_items oi ON o.id = oi.order_id
        JOIN products p ON oi.product_id = p.id
        WHERE p.seller_id = ? AND o.status = 'completed'
    ");
    $stmt->execute([$user_id]);
    $result = $stmt->fetch(PDO::FETCH_NUM);
    $userStats['total_orders'] = $result[0];
    $userStats['total_revenue'] = $result[1];

    // Recent products
    $stmt = $pdo->prepare("SELECT * FROM products WHERE seller_id = ? ORDER BY created_at DESC LIMIT 5");
    $stmt->execute([$user_id]);
    $recentProducts = $stmt->fetchAll();

} else {
    // Buyer stats
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE buyer_id = ?");
    $stmt->execute([$user_id]);
    $userStats['total_orders'] = $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE buyer_id = ? AND status = 'completed'");
    $stmt->execute([$user_id]);
    $userStats['total_spent'] = $stmt->fetchColumn();
}

// Recent orders
$stmt = $pdo->prepare("
    SELECT o.* FROM orders o
    WHERE " . ($user['role'] === 'seller' ?
        "o.id IN (SELECT DISTINCT oi.order_id FROM order_items oi JOIN products p ON oi.product_id = p.id WHERE p.seller_id = ?)" :
        "o.buyer_id = ?") . "
    ORDER BY o.created_at DESC LIMIT 5
");
$stmt->execute([$user_id]);
$recentOrders = $stmt->fetchAll();

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail User - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
    <!-- Mobile Header -->
    <div class="mobile-header d-md-none bg-dark text-white p-3 d-flex justify-content-between align-items-center sticky-top">
        <h5 class="mb-0"><i class="bi bi-shield-lock"></i> Admin Panel</h5>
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
                    <h5><i class="bi bi-shield-lock"></i> Admin Panel</h5>
                </div>
                <hr class="text-white-50 mx-3">
                <nav class="nav flex-column">
                    <a class="nav-link" href="dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
                    <a class="nav-link" href="categories.php"><i class="bi bi-tags"></i> Kategori</a>
                    <a class="nav-link active" href="users.php"><i class="bi bi-people"></i> Users</a>
                    <a class="nav-link" href="orders.php"><i class="bi bi-bag"></i> Semua Pesanan</a>
                    <a class="nav-link" href="transactions.php"><i class="bi bi-cash-stack"></i> Transaksi Escrow</a>
                    <a class="nav-link" href="reports.php"><i class="bi bi-graph-up"></i> Laporan</a>
                    <hr class="text-white-50 mx-3">
                    <a class="nav-link" href="logout.php"><i class="bi bi-box-arrow-left"></i> Logout</a>
                </nav>
            </div>

            <div class="col-md-9 col-lg-10 p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h4 class="mb-0">Detail User</h4>
                        <small class="text-muted"><?= e($user['full_name']) ?></small>
                    </div>
                    <a href="users.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
                </div>

                <div class="row">
                    <div class="col-lg-4 mb-4">
                        <!-- Profile Card -->
                        <div class="card">
                            <div class="card-body text-center">
                                <?php
                                $colors = ['seller' => 'primary', 'buyer' => 'success'];
                                $color = $colors[$user['role']] ?? 'secondary';
                                $initials = strtoupper(substr($user['full_name'], 0, 2));
                                ?>
                                <div class="avatar-lg bg-<?= $color ?> bg-opacity-10 text-<?= $color ?> mx-auto mb-3">
                                    <?= $initials ?>
                                </div>
                                <h5 class="mb-1"><?= e($user['full_name']) ?></h5>
                                <p class="text-muted mb-2">@<?= e($user['username']) ?></p>
                                <span class="badge bg-<?= $color ?> mb-3"><?= ucfirst($user['role']) ?></span>
                                <span class="badge bg-<?= $user['status'] === 'active' ? 'success' : 'danger' ?> mb-3">
                                    <?= ucfirst($user['status']) ?>
                                </span>

                                <hr>

                                <div class="text-start">
                                    <p class="mb-2"><i class="bi bi-envelope text-muted me-2"></i> <?= e($user['email']) ?></p>
                                    <?php if ($user['phone']): ?>
                                        <p class="mb-2"><i class="bi bi-phone text-muted me-2"></i> <?= e($user['phone']) ?></p>
                                    <?php endif; ?>
                                    <p class="mb-0"><i class="bi bi-calendar text-muted me-2"></i> Bergabung <?= date('d M Y', strtotime($user['created_at'])) ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-8">
                        <!-- Stats -->
                        <div class="row mb-4">
                            <?php if ($user['role'] === 'seller'): ?>
                                <div class="col-md-4 mb-3">
                                    <div class="card border-0 shadow-sm h-100">
                                        <div class="card-body text-center">
                                            <i class="bi bi-box-seam text-primary fs-1"></i>
                                            <h3 class="mt-2 mb-0"><?= $userStats['products'] ?></h3>
                                            <small class="text-muted">Produk</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <div class="card border-0 shadow-sm h-100">
                                        <div class="card-body text-center">
                                            <i class="bi bi-bag-check text-success fs-1"></i>
                                            <h3 class="mt-2 mb-0"><?= $userStats['total_orders'] ?></h3>
                                            <small class="text-muted">Penjualan</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <div class="card border-0 shadow-sm h-100">
                                        <div class="card-body text-center">
                                            <i class="bi bi-cash-stack text-warning fs-1"></i>
                                            <h5 class="mt-2 mb-0"><?= formatRupiah($userStats['total_revenue']) ?></h5>
                                            <small class="text-muted">Pendapatan</small>
                                        </div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="col-md-6 mb-3">
                                    <div class="card border-0 shadow-sm h-100">
                                        <div class="card-body text-center">
                                            <i class="bi bi-bag text-primary fs-1"></i>
                                            <h3 class="mt-2 mb-0"><?= $userStats['total_orders'] ?></h3>
                                            <small class="text-muted">Total Pesanan</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <div class="card border-0 shadow-sm h-100">
                                        <div class="card-body text-center">
                                            <i class="bi bi-wallet2 text-success fs-1"></i>
                                            <h5 class="mt-2 mb-0"><?= formatRupiah($userStats['total_spent']) ?></h5>
                                            <small class="text-muted">Total Belanja</small>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Recent Orders -->
                        <div class="card">
                            <div class="card-header bg-white">
                                <h6 class="mb-0">Pesanan Terbaru</h6>
                            </div>
                            <div class="card-body p-0">
                                <?php if (empty($recentOrders)): ?>
                                    <p class="text-muted text-center py-4 mb-0">Belum ada pesanan</p>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Order</th>
                                                    <th>Total</th>
                                                    <th>Status</th>
                                                    <th>Tanggal</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($recentOrders as $order): ?>
                                                    <tr>
                                                        <td>
                                                            <a href="order_detail.php?id=<?= $order['id'] ?>"><?= e($order['order_number']) ?></a>
                                                        </td>
                                                        <td><?= formatRupiah($order['total_amount']) ?></td>
                                                        <td><span class="badge bg-secondary"><?= ucfirst($order['status']) ?></span></td>
                                                        <td><small><?= date('d M Y', strtotime($order['created_at'])) ?></small></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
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
