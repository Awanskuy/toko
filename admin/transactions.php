<?php
/**
 * Admin Transactions - Escrow Management
 */

require_once '../config/database.php';

if (!isset($_SESSION['admin_id'])) {
    redirect('login.php');
}

$pdo = getDBConnection();

// Filter
$filter = $_GET['filter'] ?? 'all';
$search = trim($_GET['search'] ?? '');

// Build query
$whereConditions = [];
$params = [];

switch ($filter) {
    case 'pending':
        $whereConditions[] = "o.status = 'paid' AND o.escrow_status = 'pending'";
        break;
    case 'holding':
        $whereConditions[] = "o.escrow_status = 'holding'";
        break;
    case 'ready_release':
        $whereConditions[] = "o.status = 'delivered' AND o.escrow_status = 'holding'";
        break;
    case 'completed':
        $whereConditions[] = "o.escrow_status = 'released'";
        break;
    case 'refunded':
        $whereConditions[] = "o.escrow_status = 'refunded'";
        break;
}

if (!empty($search)) {
    $whereConditions[] = "(o.order_number LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

// Get orders
$sql = "
    SELECT o.*, u.full_name as buyer_name, u.email as buyer_email
    FROM orders o
    JOIN users u ON o.buyer_id = u.id
    $whereClause
    ORDER BY
        CASE
            WHEN o.status = 'paid' AND o.escrow_status = 'pending' THEN 1
            WHEN o.status = 'delivered' AND o.escrow_status = 'holding' THEN 2
            WHEN o.escrow_status = 'holding' THEN 3
            ELSE 4
        END,
        o.created_at DESC
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// Get counts for tabs
$counts = [];
$stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'paid' AND escrow_status = 'pending'");
$counts['pending'] = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE escrow_status = 'holding'");
$counts['holding'] = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'delivered' AND escrow_status = 'holding'");
$counts['ready_release'] = $stmt->fetchColumn();

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaksi Escrow - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .nav-tabs .nav-link.active { font-weight: bold; }
        .priority-high { border-left: 4px solid #dc3545; }
        .priority-medium { border-left: 4px solid #ffc107; }
    </style>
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
                    <a class="nav-link" href="dashboard.php">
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
                    <a class="nav-link active" href="transactions.php">
                        <i class="bi bi-cash-stack"></i> Transaksi Escrow
                        <?php if ($counts['pending'] > 0): ?>
                            <span class="badge bg-danger ms-2"><?= $counts['pending'] ?></span>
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
                        <h4 class="mb-0">Transaksi Escrow</h4>
                        <small class="text-muted">Kelola pembayaran dan release dana</small>
                    </div>
                </div>

                <?php if ($flash): ?>
                    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">
                        <?= e($flash['message']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Filter Tabs -->
                <ul class="nav nav-tabs mb-4">
                    <li class="nav-item">
                        <a class="nav-link <?= $filter === 'all' ? 'active' : '' ?>" href="?filter=all">
                            Semua
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $filter === 'pending' ? 'active' : '' ?>" href="?filter=pending">
                            Perlu Verifikasi
                            <?php if ($counts['pending'] > 0): ?>
                                <span class="badge bg-danger"><?= $counts['pending'] ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $filter === 'holding' ? 'active' : '' ?>" href="?filter=holding">
                            Dalam Escrow
                            <?php if ($counts['holding'] > 0): ?>
                                <span class="badge bg-info"><?= $counts['holding'] ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $filter === 'ready_release' ? 'active' : '' ?>" href="?filter=ready_release">
                            Siap Release
                            <?php if ($counts['ready_release'] > 0): ?>
                                <span class="badge bg-success"><?= $counts['ready_release'] ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $filter === 'completed' ? 'active' : '' ?>" href="?filter=completed">
                            Selesai
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $filter === 'refunded' ? 'active' : '' ?>" href="?filter=refunded">
                            Refund
                        </a>
                    </li>
                </ul>

                <!-- Search -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <input type="hidden" name="filter" value="<?= e($filter) ?>">
                            <div class="col-md-10">
                                <input type="text" class="form-control" name="search"
                                       value="<?= e($search) ?>" placeholder="Cari order number, nama buyer, atau email...">
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-search"></i> Cari
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Orders Table -->
                <div class="card">
                    <div class="card-body p-0">
                        <?php if (empty($orders)): ?>
                            <div class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1"></i>
                                <p class="mt-2">Tidak ada transaksi</p>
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
                                        <?php foreach ($orders as $order): ?>
                                            <?php
                                            $priority = '';
                                            if ($order['status'] === 'paid' && $order['escrow_status'] === 'pending') {
                                                $priority = 'priority-high';
                                            } elseif ($order['status'] === 'delivered' && $order['escrow_status'] === 'holding') {
                                                $priority = 'priority-medium';
                                            }
                                            ?>
                                            <tr class="<?= $priority ?>">
                                                <td>
                                                    <strong>#<?= e($order['order_number']) ?></strong>
                                                    <?php if ($order['payment_proof']): ?>
                                                        <br><small class="text-success"><i class="bi bi-check-circle"></i> Bukti ada</small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div><?= e($order['buyer_name']) ?></div>
                                                    <small class="text-muted"><?= e($order['buyer_email']) ?></small>
                                                </td>
                                                <td><strong><?= formatRupiah($order['total_amount']) ?></strong></td>
                                                <td>
                                                    <?php
                                                    $statusBadge = match($order['status']) {
                                                        'pending' => 'secondary',
                                                        'waiting_payment' => 'warning',
                                                        'paid' => 'warning',
                                                        'processing' => 'info',
                                                        'shipped' => 'primary',
                                                        'delivered' => 'success',
                                                        'completed' => 'success',
                                                        'cancelled' => 'danger',
                                                        'refunded' => 'danger',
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
                                                        'pending' => 'secondary',
                                                        'holding' => 'info',
                                                        'released' => 'success',
                                                        'refunded' => 'danger',
                                                        default => 'secondary'
                                                    };
                                                    ?>
                                                    <span class="badge bg-<?= $escrowBadge ?>">
                                                        <?= ucfirst($order['escrow_status']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <small><?= date('d/m/Y', strtotime($order['created_at'])) ?></small>
                                                    <br><small class="text-muted"><?= date('H:i', strtotime($order['created_at'])) ?></small>
                                                </td>
                                                <td>
                                                    <a href="order_detail.php?id=<?= $order['id'] ?>"
                                                       class="btn btn-sm btn-primary">
                                                        <i class="bi bi-eye"></i> Detail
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
