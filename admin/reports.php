<?php
/**
 * Admin Reports & Analytics
 */

require_once '../config/database.php';

if (!isset($_SESSION['admin_id'])) {
    redirect('login.php');
}

$pdo = getDBConnection();

// Date range
$period = $_GET['period'] ?? 'month';
$customFrom = $_GET['from'] ?? '';
$customTo = $_GET['to'] ?? '';

switch ($period) {
    case 'today':
        $dateFrom = date('Y-m-d');
        $dateTo = date('Y-m-d');
        $periodLabel = 'Hari Ini';
        break;
    case 'week':
        $dateFrom = date('Y-m-d', strtotime('-7 days'));
        $dateTo = date('Y-m-d');
        $periodLabel = '7 Hari Terakhir';
        break;
    case 'month':
        $dateFrom = date('Y-m-d', strtotime('-30 days'));
        $dateTo = date('Y-m-d');
        $periodLabel = '30 Hari Terakhir';
        break;
    case 'year':
        $dateFrom = date('Y-m-d', strtotime('-1 year'));
        $dateTo = date('Y-m-d');
        $periodLabel = '1 Tahun Terakhir';
        break;
    case 'custom':
        $dateFrom = $customFrom ?: date('Y-m-d', strtotime('-30 days'));
        $dateTo = $customTo ?: date('Y-m-d');
        $periodLabel = 'Custom';
        break;
    default:
        $dateFrom = date('Y-m-d', strtotime('-30 days'));
        $dateTo = date('Y-m-d');
        $periodLabel = '30 Hari Terakhir';
}

// Overview Stats
$stats = [];

// Total Revenue (completed orders)
$stmt = $pdo->prepare("
    SELECT COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as revenue
    FROM orders
    WHERE status = 'completed' AND DATE(created_at) BETWEEN ? AND ?
");
$stmt->execute([$dateFrom, $dateTo]);
$result = $stmt->fetch();
$stats['completed_orders'] = $result['orders'];
$stats['revenue'] = $result['revenue'];

// All orders in period
$stmt = $pdo->prepare("
    SELECT COUNT(*) as total, COALESCE(SUM(total_amount), 0) as amount
    FROM orders
    WHERE DATE(created_at) BETWEEN ? AND ?
");
$stmt->execute([$dateFrom, $dateTo]);
$result = $stmt->fetch();
$stats['total_orders'] = $result['total'];
$stats['total_amount'] = $result['amount'];

// Escrow stats
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(total_amount), 0)
    FROM orders
    WHERE escrow_status = 'holding'
");
$stmt->execute();
$stats['escrow_holding'] = $stmt->fetchColumn();

// New users
$stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE DATE(created_at) BETWEEN ? AND ?");
$stmt->execute([$dateFrom, $dateTo]);
$stats['new_users'] = $stmt->fetchColumn();

// Orders by status
$stmt = $pdo->prepare("
    SELECT status, COUNT(*) as count, COALESCE(SUM(total_amount), 0) as amount
    FROM orders
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY status
");
$stmt->execute([$dateFrom, $dateTo]);
$ordersByStatus = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Daily orders chart data
$stmt = $pdo->prepare("
    SELECT DATE(created_at) as date, COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as amount
    FROM orders
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY DATE(created_at)
    ORDER BY date
");
$stmt->execute([$dateFrom, $dateTo]);
$dailyData = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Top sellers
$stmt = $pdo->prepare("
    SELECT u.id, u.full_name, u.email,
           COUNT(DISTINCT o.id) as total_orders,
           COALESCE(SUM(oi.subtotal), 0) as total_sales
    FROM users u
    JOIN products p ON u.id = p.seller_id
    JOIN order_items oi ON p.id = oi.product_id
    JOIN orders o ON oi.order_id = o.id
    WHERE o.status = 'completed' AND DATE(o.created_at) BETWEEN ? AND ?
    GROUP BY u.id
    ORDER BY total_sales DESC
    LIMIT 5
");
$stmt->execute([$dateFrom, $dateTo]);
$topSellers = $stmt->fetchAll();

// Top products
$stmt = $pdo->prepare("
    SELECT p.id, p.name, p.image,
           SUM(oi.quantity) as total_sold,
           COALESCE(SUM(oi.subtotal), 0) as total_revenue
    FROM products p
    JOIN order_items oi ON p.id = oi.product_id
    JOIN orders o ON oi.order_id = o.id
    WHERE o.status = 'completed' AND DATE(o.created_at) BETWEEN ? AND ?
    GROUP BY p.id
    ORDER BY total_sold DESC
    LIMIT 5
");
$stmt->execute([$dateFrom, $dateTo]);
$topProducts = $stmt->fetchAll();

// Recent transactions
$stmt = $pdo->prepare("
    SELECT et.*, o.order_number, a.full_name as admin_name
    FROM escrow_transactions et
    JOIN orders o ON et.order_id = o.id
    LEFT JOIN admins a ON et.admin_id = a.id
    WHERE DATE(et.created_at) BETWEEN ? AND ?
    ORDER BY et.created_at DESC
    LIMIT 10
");
$stmt->execute([$dateFrom, $dateTo]);
$recentEscrow = $stmt->fetchAll();

$statusLabels = [
    'waiting_payment' => 'Menunggu Bayar',
    'paid' => 'Dibayar',
    'processing' => 'Diproses',
    'shipped' => 'Dikirim',
    'delivered' => 'Diterima',
    'completed' => 'Selesai',
    'cancelled' => 'Batal',
    'refunded' => 'Refund'
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
                    <a class="nav-link" href="orders.php"><i class="bi bi-bag"></i> Semua Pesanan</a>
                    <a class="nav-link" href="transactions.php"><i class="bi bi-cash-stack"></i> Transaksi Escrow</a>
                    <a class="nav-link active" href="reports.php"><i class="bi bi-graph-up"></i> Laporan</a>
                    <hr class="text-white-50 mx-3">
                    <a class="nav-link" href="logout.php"><i class="bi bi-box-arrow-left"></i> Logout</a>
                </nav>
            </div>

            <div class="col-md-9 col-lg-10 p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h4 class="mb-0">Laporan & Analitik</h4>
                        <small class="text-muted">Periode: <?= $periodLabel ?> (<?= date('d M Y', strtotime($dateFrom)) ?> - <?= date('d M Y', strtotime($dateTo)) ?>)</small>
                    </div>
                </div>

                <!-- Period Filter -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3 align-items-end">
                            <div class="col-md-2">
                                <label class="form-label small">Periode</label>
                                <select class="form-select" name="period" id="periodSelect" onchange="toggleCustomDate()">
                                    <option value="today" <?= $period === 'today' ? 'selected' : '' ?>>Hari Ini</option>
                                    <option value="week" <?= $period === 'week' ? 'selected' : '' ?>>7 Hari</option>
                                    <option value="month" <?= $period === 'month' ? 'selected' : '' ?>>30 Hari</option>
                                    <option value="year" <?= $period === 'year' ? 'selected' : '' ?>>1 Tahun</option>
                                    <option value="custom" <?= $period === 'custom' ? 'selected' : '' ?>>Custom</option>
                                </select>
                            </div>
                            <div class="col-md-2" id="customFrom" style="<?= $period !== 'custom' ? 'display:none' : '' ?>">
                                <label class="form-label small">Dari</label>
                                <input type="date" class="form-control" name="from" value="<?= e($customFrom) ?>">
                            </div>
                            <div class="col-md-2" id="customTo" style="<?= $period !== 'custom' ? 'display:none' : '' ?>">
                                <label class="form-label small">Sampai</label>
                                <input type="date" class="form-control" name="to" value="<?= e($customTo) ?>">
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel"></i> Terapkan</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Stats Overview -->
                <div class="row mb-4">
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card shadow-sm h-100">
                            <div class="card-body">
                                <div class="d-flex align-items-center">
                                    <div class="icon bg-success bg-opacity-10 text-success me-3">
                                        <i class="bi bi-cash-stack fs-4"></i>
                                    </div>
                                    <div>
                                        <small class="text-muted">Pendapatan</small>
                                        <h5 class="mb-0"><?= formatRupiah($stats['revenue']) ?></h5>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card shadow-sm h-100">
                            <div class="card-body">
                                <div class="d-flex align-items-center">
                                    <div class="icon bg-primary bg-opacity-10 text-primary me-3">
                                        <i class="bi bi-bag-check fs-4"></i>
                                    </div>
                                    <div>
                                        <small class="text-muted">Pesanan Selesai</small>
                                        <h5 class="mb-0"><?= $stats['completed_orders'] ?></h5>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card shadow-sm h-100">
                            <div class="card-body">
                                <div class="d-flex align-items-center">
                                    <div class="icon bg-info bg-opacity-10 text-info me-3">
                                        <i class="bi bi-safe fs-4"></i>
                                    </div>
                                    <div>
                                        <small class="text-muted">Dana Escrow</small>
                                        <h5 class="mb-0"><?= formatRupiah($stats['escrow_holding']) ?></h5>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card shadow-sm h-100">
                            <div class="card-body">
                                <div class="d-flex align-items-center">
                                    <div class="icon bg-warning bg-opacity-10 text-warning me-3">
                                        <i class="bi bi-people fs-4"></i>
                                    </div>
                                    <div>
                                        <small class="text-muted">User Baru</small>
                                        <h5 class="mb-0"><?= $stats['new_users'] ?></h5>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row mb-4">
                    <!-- Orders Chart -->
                    <div class="col-lg-8 mb-4">
                        <div class="card h-100">
                            <div class="card-header bg-white">
                                <h6 class="mb-0"><i class="bi bi-graph-up"></i> Grafik Pesanan</h6>
                            </div>
                            <div class="card-body">
                                <canvas id="ordersChart" height="100"></canvas>
                            </div>
                        </div>
                    </div>

                    <!-- Orders by Status -->
                    <div class="col-lg-4 mb-4">
                        <div class="card h-100">
                            <div class="card-header bg-white">
                                <h6 class="mb-0"><i class="bi bi-pie-chart"></i> Status Pesanan</h6>
                            </div>
                            <div class="card-body">
                                <canvas id="statusChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row mb-4">
                    <!-- Top Sellers -->
                    <div class="col-lg-6 mb-4">
                        <div class="card h-100">
                            <div class="card-header bg-white">
                                <h6 class="mb-0"><i class="bi bi-trophy"></i> Top Sellers</h6>
                            </div>
                            <div class="card-body p-0">
                                <?php if (empty($topSellers)): ?>
                                    <p class="text-muted text-center py-4">Tidak ada data</p>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>#</th>
                                                    <th>Seller</th>
                                                    <th>Orders</th>
                                                    <th>Penjualan</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($topSellers as $i => $seller): ?>
                                                    <tr>
                                                        <td><span class="badge bg-<?= $i < 3 ? 'warning' : 'secondary' ?>"><?= $i + 1 ?></span></td>
                                                        <td>
                                                            <a href="user_detail.php?id=<?= $seller['id'] ?>"><?= e($seller['full_name']) ?></a>
                                                        </td>
                                                        <td><?= $seller['total_orders'] ?></td>
                                                        <td><strong><?= formatRupiah($seller['total_sales']) ?></strong></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Top Products -->
                    <div class="col-lg-6 mb-4">
                        <div class="card h-100">
                            <div class="card-header bg-white">
                                <h6 class="mb-0"><i class="bi bi-star"></i> Top Produk</h6>
                            </div>
                            <div class="card-body p-0">
                                <?php if (empty($topProducts)): ?>
                                    <p class="text-muted text-center py-4">Tidak ada data</p>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>#</th>
                                                    <th>Produk</th>
                                                    <th>Terjual</th>
                                                    <th>Revenue</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($topProducts as $i => $product): ?>
                                                    <tr>
                                                        <td><span class="badge bg-<?= $i < 3 ? 'warning' : 'secondary' ?>"><?= $i + 1 ?></span></td>
                                                        <td><?= e($product['name']) ?></td>
                                                        <td><?= $product['total_sold'] ?></td>
                                                        <td><strong><?= formatRupiah($product['total_revenue']) ?></strong></td>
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

                <!-- Recent Escrow Transactions -->
                <div class="card">
                    <div class="card-header bg-white">
                        <h6 class="mb-0"><i class="bi bi-clock-history"></i> Transaksi Escrow Terbaru</h6>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($recentEscrow)): ?>
                            <p class="text-muted text-center py-4">Tidak ada transaksi</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Order</th>
                                            <th>Aksi</th>
                                            <th>Jumlah</th>
                                            <th>Admin</th>
                                            <th>Tanggal</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentEscrow as $tx): ?>
                                            <?php
                                            $actionLabels = [
                                                'hold' => ['Dana Ditahan', 'info'],
                                                'release' => ['Dana Direlease', 'success'],
                                                'refund' => ['Refund', 'danger'],
                                                'payment_received' => ['Pembayaran Diterima', 'warning']
                                            ];
                                            $al = $actionLabels[$tx['action']] ?? ['Unknown', 'secondary'];
                                            ?>
                                            <tr>
                                                <td><a href="order_detail.php?id=<?= $tx['order_id'] ?>"><?= e($tx['order_number']) ?></a></td>
                                                <td><span class="badge bg-<?= $al[1] ?>"><?= $al[0] ?></span></td>
                                                <td><?= formatRupiah($tx['amount']) ?></td>
                                                <td><?= e($tx['admin_name'] ?? '-') ?></td>
                                                <td><small><?= date('d M Y H:i', strtotime($tx['created_at'])) ?></small></td>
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

        function toggleCustomDate() {
            const period = document.getElementById('periodSelect').value;
            document.getElementById('customFrom').style.display = period === 'custom' ? '' : 'none';
            document.getElementById('customTo').style.display = period === 'custom' ? '' : 'none';
        }

        // Orders Chart
        const dailyData = <?= json_encode($dailyData) ?>;
        const labels = dailyData.map(d => d.date);
        const orders = dailyData.map(d => d.orders);
        const amounts = dailyData.map(d => d.amount);

        new Chart(document.getElementById('ordersChart'), {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Jumlah Pesanan',
                    data: orders,
                    borderColor: '#667eea',
                    backgroundColor: 'rgba(102, 126, 234, 0.1)',
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true }
                }
            }
        });

        // Status Chart
        const statusData = <?= json_encode($ordersByStatus) ?>;
        const statusLabels = <?= json_encode($statusLabels) ?>;
        const statusColors = {
            'waiting_payment': '#6c757d',
            'paid': '#ffc107',
            'processing': '#0d6efd',
            'shipped': '#0dcaf0',
            'delivered': '#198754',
            'completed': '#20c997',
            'cancelled': '#dc3545',
            'refunded': '#fd7e14'
        };

        new Chart(document.getElementById('statusChart'), {
            type: 'doughnut',
            data: {
                labels: statusData.map(d => statusLabels[d.status] || d.status),
                datasets: [{
                    data: statusData.map(d => d.count),
                    backgroundColor: statusData.map(d => statusColors[d.status] || '#6c757d')
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });
    </script>
</body>
</html>
