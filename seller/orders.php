<?php
/**
 * Seller Orders Page
 * Halaman daftar pesanan yang mengandung produk seller
 */

require_once '../config/database.php';

// Check login & role
if (!isLoggedIn() || !hasRole('seller')) {
    setFlashMessage('error', 'Akses ditolak. Silakan login sebagai seller.');
    redirect('../auth/login.php');
}

$pdo = getDBConnection();
$seller_id = $_SESSION['user_id'];

// Pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 15;
$offset = ($page - 1) * $perPage;

// Filter by status
$statusFilter = $_GET['status'] ?? '';

// Build query - Get orders containing seller's products
$whereConditions = ["p.seller_id = ?"];
$params = [$seller_id];

if (!empty($statusFilter)) {
    $whereConditions[] = "o.status = ?";
    $params[] = $statusFilter;
}

$whereClause = implode(' AND ', $whereConditions);

// Count total orders
$countSql = "
    SELECT COUNT(DISTINCT o.id)
    FROM orders o
    JOIN order_items oi ON o.id = oi.order_id
    JOIN products p ON oi.product_id = p.id
    WHERE $whereClause
";
$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$totalOrders = $stmt->fetchColumn();
$totalPages = ceil($totalOrders / $perPage);

// Get orders
$sql = "
    SELECT DISTINCT o.*, u.full_name as buyer_name, u.email as buyer_email, u.phone as buyer_phone,
           (SELECT SUM(oi2.subtotal)
            FROM order_items oi2
            JOIN products p2 ON oi2.product_id = p2.id
            WHERE oi2.order_id = o.id AND p2.seller_id = ?) as seller_total
    FROM orders o
    JOIN order_items oi ON o.id = oi.order_id
    JOIN products p ON oi.product_id = p.id
    JOIN users u ON o.buyer_id = u.id
    WHERE $whereClause
    ORDER BY o.created_at DESC
    LIMIT ? OFFSET ?
";
$stmt = $pdo->prepare($sql);
$stmt->execute(array_merge([$seller_id], $params, [$perPage, $offset]));
$orders = $stmt->fetchAll();

// Get pending orders count for badge
$stmt = $pdo->prepare("
    SELECT COUNT(DISTINCT o.id)
    FROM orders o
    JOIN order_items oi ON o.id = oi.order_id
    JOIN products p ON oi.product_id = p.id
    WHERE p.seller_id = ? AND o.status IN ('pending', 'paid')
");
$stmt->execute([$seller_id]);
$pendingCount = $stmt->fetchColumn();

$flash = getFlashMessage();

// Status options and colors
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
    <title>Pesanan - Marketplace</title>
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
                    <a class="nav-link" href="dashboard.php">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                    <a class="nav-link" href="manage_products.php">
                        <i class="bi bi-box-seam"></i> Kelola Produk
                    </a>
                    <a class="nav-link" href="add_product.php">
                        <i class="bi bi-plus-circle"></i> Tambah Produk
                    </a>
                    <a class="nav-link active" href="orders.php">
                        <i class="bi bi-bag-check"></i> Pesanan
                        <?php if ($pendingCount > 0): ?>
                            <span class="badge bg-danger ms-2"><?= $pendingCount ?></span>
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
                        <h4 class="mb-0">Pesanan</h4>
                        <small class="text-muted">Total: <?= $totalOrders ?> pesanan</small>
                    </div>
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
                        <form method="GET" action="" class="row g-3 align-items-center">
                            <div class="col-auto">
                                <label class="form-label mb-0">Filter Status:</label>
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="status" onchange="this.form.submit()">
                                    <option value="">Semua Status</option>
                                    <?php foreach ($statusOptions as $key => $opt): ?>
                                        <option value="<?= $key ?>" <?= $statusFilter === $key ? 'selected' : '' ?>>
                                            <?= $opt['label'] ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php if ($statusFilter): ?>
                                <div class="col-auto">
                                    <a href="orders.php" class="btn btn-outline-secondary btn-sm">
                                        <i class="bi bi-x"></i> Reset
                                    </a>
                                </div>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>

                <!-- Orders Table -->
                <div class="card shadow-sm">
                    <div class="card-body p-0">
                        <?php if (empty($orders)): ?>
                            <div class="text-center py-5">
                                <i class="bi bi-inbox text-muted" style="font-size: 4rem;"></i>
                                <h5 class="mt-3">Belum ada pesanan</h5>
                                <p class="text-muted">Pesanan dari produk Anda akan muncul di sini</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>Order #</th>
                                            <th>Pembeli</th>
                                            <th>Total (Produk Anda)</th>
                                            <th>Status</th>
                                            <th>Tanggal</th>
                                            <th style="width: 100px;">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($orders as $order): ?>
                                            <tr>
                                                <td>
                                                    <a href="order_detail.php?id=<?= $order['id'] ?>" class="text-decoration-none fw-bold">
                                                        <?= e($order['order_number']) ?>
                                                    </a>
                                                </td>
                                                <td>
                                                    <strong><?= e($order['buyer_name']) ?></strong>
                                                    <br>
                                                    <small class="text-muted"><?= e($order['buyer_email']) ?></small>
                                                </td>
                                                <td><?= formatRupiah($order['seller_total']) ?></td>
                                                <td>
                                                    <span class="badge <?= $statusOptions[$order['status']]['class'] ?? 'bg-secondary' ?> badge-status">
                                                        <?= $statusOptions[$order['status']]['label'] ?? ucfirst($order['status']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?= date('d M Y', strtotime($order['created_at'])) ?>
                                                    <br>
                                                    <small class="text-muted"><?= date('H:i', strtotime($order['created_at'])) ?></small>
                                                </td>
                                                <td>
                                                    <a href="order_detail.php?id=<?= $order['id'] ?>"
                                                       class="btn btn-sm btn-outline-primary" title="Detail">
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
                                        Menampilkan <?= $offset + 1 ?> - <?= min($offset + $perPage, $totalOrders) ?>
                                        dari <?= $totalOrders ?> pesanan
                                    </small>
                                    <nav>
                                        <ul class="pagination pagination-sm mb-0">
                                            <?php
                                            $queryParams = $_GET;
                                            unset($queryParams['page']);
                                            $queryString = http_build_query($queryParams);
                                            ?>

                                            <!-- Previous -->
                                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                                <a class="page-link"
                                                   href="?page=<?= $page - 1 ?><?= $queryString ? '&' . $queryString : '' ?>">
                                                    &laquo;
                                                </a>
                                            </li>

                                            <!-- Page numbers -->
                                            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                                    <a class="page-link"
                                                       href="?page=<?= $i ?><?= $queryString ? '&' . $queryString : '' ?>">
                                                        <?= $i ?>
                                                    </a>
                                                </li>
                                            <?php endfor; ?>

                                            <!-- Next -->
                                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                                <a class="page-link"
                                                   href="?page=<?= $page + 1 ?><?= $queryString ? '&' . $queryString : '' ?>">
                                                    &raquo;
                                                </a>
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
