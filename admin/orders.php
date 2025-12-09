<?php
/**
 * Admin - Semua Pesanan
 */

require_once '../config/database.php';

if (!isset($_SESSION['admin_id'])) {
    redirect('login.php');
}

$pdo = getDBConnection();

// Filters
$statusFilter = $_GET['status'] ?? '';
$search = trim($_GET['search'] ?? '');
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

// Pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Build query
$whereConditions = [];
$params = [];

if (!empty($statusFilter)) {
    $whereConditions[] = "o.status = ?";
    $params[] = $statusFilter;
}

if (!empty($search)) {
    $whereConditions[] = "(o.order_number LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($dateFrom)) {
    $whereConditions[] = "DATE(o.created_at) >= ?";
    $params[] = $dateFrom;
}

if (!empty($dateTo)) {
    $whereConditions[] = "DATE(o.created_at) <= ?";
    $params[] = $dateTo;
}

$whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

// Count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM orders o JOIN users u ON o.buyer_id = u.id $whereClause");
$stmt->execute($params);
$totalOrders = $stmt->fetchColumn();
$totalPages = ceil($totalOrders / $perPage);

// Get orders
$sql = "
    SELECT o.*, u.full_name as buyer_name, u.email as buyer_email
    FROM orders o
    JOIN users u ON o.buyer_id = u.id
    $whereClause
    ORDER BY o.created_at DESC
    LIMIT $perPage OFFSET $offset
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// Stats by status
$statusStats = [];
$stmt = $pdo->query("SELECT status, COUNT(*) as count, SUM(total_amount) as total FROM orders GROUP BY status");
while ($row = $stmt->fetch()) {
    $statusStats[$row['status']] = $row;
}

$flash = getFlashMessage();

$statusOptions = [
    'waiting_payment' => ['label' => 'Menunggu Bayar', 'class' => 'secondary'],
    'paid' => ['label' => 'Dibayar', 'class' => 'warning'],
    'processing' => ['label' => 'Diproses', 'class' => 'primary'],
    'shipped' => ['label' => 'Dikirim', 'class' => 'info'],
    'delivered' => ['label' => 'Diterima', 'class' => 'success'],
    'completed' => ['label' => 'Selesai', 'class' => 'success'],
    'cancelled' => ['label' => 'Batal', 'class' => 'danger'],
    'refunded' => ['label' => 'Refund', 'class' => 'danger']
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Semua Pesanan - Admin</title>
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
                    <a class="nav-link" href="users.php"><i class="bi bi-people"></i> Users</a>
                    <a class="nav-link active" href="orders.php"><i class="bi bi-bag"></i> Semua Pesanan</a>
                    <a class="nav-link" href="transactions.php"><i class="bi bi-cash-stack"></i> Transaksi Escrow</a>
                    <a class="nav-link" href="reports.php"><i class="bi bi-graph-up"></i> Laporan</a>
                    <hr class="text-white-50 mx-3">
                    <a class="nav-link" href="logout.php"><i class="bi bi-box-arrow-left"></i> Logout</a>
                </nav>
            </div>

            <div class="col-md-9 col-lg-10 p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h4 class="mb-0">Semua Pesanan</h4>
                        <small class="text-muted">Total: <?= $totalOrders ?> pesanan</small>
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
                    <?php
                    $displayStats = [
                        ['waiting_payment', 'clock', 'secondary'],
                        ['paid', 'credit-card', 'warning'],
                        ['processing', 'gear', 'primary'],
                        ['shipped', 'truck', 'info'],
                        ['completed', 'check-circle', 'success'],
                    ];
                    foreach ($displayStats as $stat):
                        $key = $stat[0];
                        $count = $statusStats[$key]['count'] ?? 0;
                    ?>
                        <div class="col mb-3">
                            <div class="card border-0 shadow-sm h-100">
                                <div class="card-body text-center py-3">
                                    <i class="bi bi-<?= $stat[1] ?> text-<?= $stat[2] ?> fs-4"></i>
                                    <h4 class="mb-0 mt-2"><?= $count ?></h4>
                                    <small class="text-muted"><?= $statusOptions[$key]['label'] ?></small>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Filters -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <input type="text" class="form-control" name="search" value="<?= e($search) ?>" placeholder="Cari order, nama, email...">
                            </div>
                            <div class="col-md-2">
                                <select class="form-select" name="status">
                                    <option value="">Semua Status</option>
                                    <?php foreach ($statusOptions as $key => $opt): ?>
                                        <option value="<?= $key ?>" <?= $statusFilter === $key ? 'selected' : '' ?>><?= $opt['label'] ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <input type="date" class="form-control" name="date_from" value="<?= e($dateFrom) ?>" placeholder="Dari">
                            </div>
                            <div class="col-md-2">
                                <input type="date" class="form-control" name="date_to" value="<?= e($dateTo) ?>" placeholder="Sampai">
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-search"></i> Filter</button>
                            </div>
                            <div class="col-md-1">
                                <a href="orders.php" class="btn btn-outline-secondary w-100">Reset</a>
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
                                <p class="mt-2">Tidak ada pesanan ditemukan</p>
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
                                            <tr>
                                                <td>
                                                    <a href="order_detail.php?id=<?= $order['id'] ?>" class="fw-bold text-decoration-none">
                                                        <?= e($order['order_number']) ?>
                                                    </a>
                                                </td>
                                                <td>
                                                    <div><?= e($order['buyer_name']) ?></div>
                                                    <small class="text-muted"><?= e($order['buyer_email']) ?></small>
                                                </td>
                                                <td><strong><?= formatRupiah($order['total_amount']) ?></strong></td>
                                                <td>
                                                    <span class="badge bg-<?= $statusOptions[$order['status']]['class'] ?? 'secondary' ?>">
                                                        <?= $statusOptions[$order['status']]['label'] ?? ucfirst($order['status']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php
                                                    $escrowClass = match($order['escrow_status']) {
                                                        'holding' => 'info',
                                                        'released' => 'success',
                                                        'refunded' => 'danger',
                                                        default => 'secondary'
                                                    };
                                                    ?>
                                                    <span class="badge bg-<?= $escrowClass ?>"><?= ucfirst($order['escrow_status']) ?></span>
                                                </td>
                                                <td>
                                                    <small><?= date('d M Y', strtotime($order['created_at'])) ?></small>
                                                    <br><small class="text-muted"><?= date('H:i', strtotime($order['created_at'])) ?></small>
                                                </td>
                                                <td>
                                                    <a href="order_detail.php?id=<?= $order['id'] ?>" class="btn btn-sm btn-outline-primary">
                                                        <i class="bi bi-eye"></i> Detail
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Pagination -->
                            <?php if ($totalPages > 1): ?>
                                <div class="d-flex justify-content-between align-items-center p-3">
                                    <small class="text-muted">
                                        Menampilkan <?= $offset + 1 ?> - <?= min($offset + $perPage, $totalOrders) ?> dari <?= $totalOrders ?>
                                    </small>
                                    <nav>
                                        <ul class="pagination pagination-sm mb-0">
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
                                </div>
                            <?php endif; ?>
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
