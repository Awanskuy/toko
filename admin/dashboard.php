<?php
/**
 * Admin Dashboard
 * Pusat kontrol escrow system
 */

require_once '../config/database.php';

// Check admin login
if (!isset($_SESSION['admin_id'])) {
    redirect('login.php');
}

$pdo = getDBConnection();

// Get statistics
$stats = [];

// Total orders
$stmt = $pdo->query("SELECT COUNT(*) FROM orders");
$stats['total_orders'] = $stmt->fetchColumn();

// Orders waiting payment verification
$stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'paid' AND escrow_status = 'pending'");
$stats['pending_verification'] = $stmt->fetchColumn();

// Orders in escrow (holding)
$stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE escrow_status = 'holding'");
$stats['in_escrow'] = $stmt->fetchColumn();

// Total escrow amount being held
$stmt = $pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE escrow_status = 'holding'");
$stats['escrow_amount'] = $stmt->fetchColumn();

// Orders ready for release (buyer confirmed)
$stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'delivered' AND escrow_status = 'holding'");
$stats['ready_release'] = $stmt->fetchColumn();

// Completed transactions
$stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'completed'");
$stats['completed'] = $stmt->fetchColumn();

// Recent orders needing attention
$stmt = $pdo->query("
    SELECT o.*, u.full_name as buyer_name, u.email as buyer_email
    FROM orders o
    JOIN users u ON o.buyer_id = u.id
    WHERE o.status IN ('paid', 'delivered')
    OR (o.escrow_status = 'holding' AND o.status != 'completed')
    ORDER BY o.created_at DESC
    LIMIT 10
");
$recentOrders = $stmt->fetchAll();

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Marketplace</title>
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
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 px-0 sidebar" id="sidebar">
                <div class="p-3 text-white">
                    <h5><i class="bi bi-shield-lock"></i> Admin Panel</h5>
                    <small class="text-white-50">Escrow System</small>
                </div>
                <hr class="text-white-50 mx-3">
                <nav class="nav flex-column">
                    <a class="nav-link active" href="dashboard.php">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                    <a class="nav-link" href="categories.php">
                        <i class="bi bi-tags"></i> Kategori
                    </a>
                    <a class="nav-link" href="users.php">
                        <i class="bi bi-people"></i> Users
                    </a>
                    <a class="nav-link" href="orders.php">
                        <i class="bi bi-bag"></i> Semua Pesanan
                    </a>
                    <a class="nav-link" href="transactions.php">
                        <i class="bi bi-cash-stack"></i> Transaksi Escrow
                        <?php if ($stats['pending_verification'] > 0): ?>
                            <span class="badge bg-danger ms-2"><?= $stats['pending_verification'] ?></span>
                        <?php endif; ?>
                    </a>
                    <a class="nav-link" href="reports.php">
                        <i class="bi bi-graph-up"></i> Laporan
                    </a>
                    <hr class="text-white-50 mx-3">
                    <a class="nav-link" href="logout.php">
                        <i class="bi bi-box-arrow-left"></i> Logout
                    </a>
                </nav>
            </div>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h4 class="mb-0">Dashboard</h4>
                        <small class="text-muted">Selamat datang, <?= e($_SESSION['admin_name']) ?></small>
                    </div>
                    <div class="text-muted">
                        <i class="bi bi-calendar"></i> <?= date('d M Y, H:i') ?>
                    </div>
                </div>

                <?php if ($flash): ?>
                    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">
                        <?= e($flash['message']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Stats Cards -->
                <div class="row mb-4">
                    <div class="col-md-4 col-lg-2 mb-3">
                        <div class="card stat-card shadow-sm h-100">
                            <div class="card-body">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-primary bg-opacity-10 text-primary me-3">
                                        <i class="bi bi-bag"></i>
                                    </div>
                                    <div>
                                        <h3 class="mb-0"><?= $stats['total_orders'] ?></h3>
                                        <small class="text-muted">Total Order</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4 col-lg-2 mb-3">
                        <div class="card stat-card shadow-sm h-100 border-warning">
                            <div class="card-body">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-warning bg-opacity-10 text-warning me-3">
                                        <i class="bi bi-hourglass-split"></i>
                                    </div>
                                    <div>
                                        <h3 class="mb-0"><?= $stats['pending_verification'] ?></h3>
                                        <small class="text-muted">Verifikasi</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4 col-lg-2 mb-3">
                        <div class="card stat-card shadow-sm h-100 border-info">
                            <div class="card-body">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-info bg-opacity-10 text-info me-3">
                                        <i class="bi bi-safe"></i>
                                    </div>
                                    <div>
                                        <h3 class="mb-0"><?= $stats['in_escrow'] ?></h3>
                                        <small class="text-muted">In Escrow</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4 col-lg-2 mb-3">
                        <div class="card stat-card shadow-sm h-100 border-success">
                            <div class="card-body">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-success bg-opacity-10 text-success me-3">
                                        <i class="bi bi-check2-circle"></i>
                                    </div>
                                    <div>
                                        <h3 class="mb-0"><?= $stats['ready_release'] ?></h3>
                                        <small class="text-muted">Siap Release</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4 col-lg-2 mb-3">
                        <div class="card stat-card shadow-sm h-100">
                            <div class="card-body">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-secondary bg-opacity-10 text-secondary me-3">
                                        <i class="bi bi-trophy"></i>
                                    </div>
                                    <div>
                                        <h3 class="mb-0"><?= $stats['completed'] ?></h3>
                                        <small class="text-muted">Selesai</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4 col-lg-2 mb-3">
                        <div class="card stat-card shadow-sm h-100 bg-primary text-white">
                            <div class="card-body">
                                <div>
                                    <small class="opacity-75">Dana Escrow</small>
                                    <h5 class="mb-0"><?= formatRupiah($stats['escrow_amount']) ?></h5>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Escrow Flow Diagram -->
                <div class="card mb-4">
                    <div class="card-header bg-white">
                        <h6 class="mb-0"><i class="bi bi-diagram-3"></i> Alur Escrow System</h6>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center text-center flex-wrap">
                            <div class="p-2">
                                <div class="rounded-circle bg-warning bg-opacity-10 p-3 d-inline-block mb-2">
                                    <i class="bi bi-credit-card text-warning fs-4"></i>
                                </div>
                                <div class="small fw-bold">1. Buyer Bayar</div>
                                <div class="text-muted small">Upload bukti</div>
                            </div>
                            <i class="bi bi-arrow-right text-muted d-none d-md-block"></i>
                            <div class="p-2">
                                <div class="rounded-circle bg-info bg-opacity-10 p-3 d-inline-block mb-2">
                                    <i class="bi bi-shield-check text-info fs-4"></i>
                                </div>
                                <div class="small fw-bold">2. Admin Verifikasi</div>
                                <div class="text-muted small">Hold dana</div>
                            </div>
                            <i class="bi bi-arrow-right text-muted d-none d-md-block"></i>
                            <div class="p-2">
                                <div class="rounded-circle bg-primary bg-opacity-10 p-3 d-inline-block mb-2">
                                    <i class="bi bi-truck text-primary fs-4"></i>
                                </div>
                                <div class="small fw-bold">3. Seller Kirim</div>
                                <div class="text-muted small">Input resi</div>
                            </div>
                            <i class="bi bi-arrow-right text-muted d-none d-md-block"></i>
                            <div class="p-2">
                                <div class="rounded-circle bg-success bg-opacity-10 p-3 d-inline-block mb-2">
                                    <i class="bi bi-box-seam text-success fs-4"></i>
                                </div>
                                <div class="small fw-bold">4. Buyer Terima</div>
                                <div class="text-muted small">Konfirmasi</div>
                            </div>
                            <i class="bi bi-arrow-right text-muted d-none d-md-block"></i>
                            <div class="p-2">
                                <div class="rounded-circle bg-success bg-opacity-10 p-3 d-inline-block mb-2">
                                    <i class="bi bi-cash-coin text-success fs-4"></i>
                                </div>
                                <div class="small fw-bold">5. Release Dana</div>
                                <div class="text-muted small">Ke seller</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Recent Orders Needing Attention -->
                <div class="card">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="bi bi-exclamation-triangle"></i> Perlu Perhatian</h6>
                        <a href="transactions.php" class="btn btn-sm btn-primary">Lihat Semua</a>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($recentOrders)): ?>
                            <div class="text-center py-5 text-muted">
                                <i class="bi bi-check-circle fs-1"></i>
                                <p class="mt-2">Tidak ada transaksi yang perlu ditangani</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Order</th>
                                            <th>Buyer</th>
                                            <th>Total</th>
                                            <th>Status</th>
                                            <th>Escrow</th>
                                            <th>Tanggal</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentOrders as $order): ?>
                                            <tr>
                                                <td>
                                                    <strong>#<?= e($order['order_number']) ?></strong>
                                                </td>
                                                <td>
                                                    <div><?= e($order['buyer_name']) ?></div>
                                                    <small class="text-muted"><?= e($order['buyer_email']) ?></small>
                                                </td>
                                                <td><?= formatRupiah($order['total_amount']) ?></td>
                                                <td>
                                                    <?php
                                                    $statusBadge = match($order['status']) {
                                                        'paid' => 'warning',
                                                        'processing' => 'info',
                                                        'shipped' => 'primary',
                                                        'delivered' => 'success',
                                                        'completed' => 'success',
                                                        default => 'secondary'
                                                    };
                                                    ?>
                                                    <span class="badge bg-<?= $statusBadge ?>">
                                                        <?= ucfirst($order['status']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php
                                                    $escrowBadge = match($order['escrow_status']) {
                                                        'pending' => 'warning',
                                                        'holding' => 'info',
                                                        'released' => 'success',
                                                        'refunded' => 'danger',
                                                        default => 'secondary'
                                                    };
                                                    ?>
                                                    <span class="badge bg-<?= $escrowBadge ?> escrow-badge">
                                                        <?= ucfirst($order['escrow_status']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <small><?= date('d/m/Y H:i', strtotime($order['created_at'])) ?></small>
                                                </td>
                                                <td>
                                                    <a href="order_detail.php?id=<?= $order['id'] ?>"
                                                       class="btn btn-sm btn-outline-primary">
                                                        <i class="bi bi-eye"></i>
                                                    </a>
                                                </td>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('show');
            document.querySelector('.sidebar-overlay').classList.toggle('show');
        }
    </script>
</body>
</html>
