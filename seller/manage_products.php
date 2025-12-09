<?php
/**
 * Manage Products Page
 * Halaman untuk seller mengelola daftar produk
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
$perPage = 10;
$offset = ($page - 1) * $perPage;

// Search & Filter
$search = trim($_GET['search'] ?? '');
$categoryFilter = $_GET['category'] ?? '';
$statusFilter = $_GET['status'] ?? '';

// Build query
$whereConditions = ["p.seller_id = ?"];
$params = [$seller_id];

if (!empty($search)) {
    $whereConditions[] = "(p.name LIKE ? OR p.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($categoryFilter)) {
    $whereConditions[] = "p.category_id = ?";
    $params[] = $categoryFilter;
}

if (!empty($statusFilter)) {
    $whereConditions[] = "p.status = ?";
    $params[] = $statusFilter;
}

$whereClause = implode(' AND ', $whereConditions);

// Count total products
$countSql = "SELECT COUNT(*) FROM products p WHERE $whereClause";
$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$totalProducts = $stmt->fetchColumn();
$totalPages = ceil($totalProducts / $perPage);

// Get products
$sql = "
    SELECT p.*, c.name as category_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE $whereClause
    ORDER BY p.created_at DESC
    LIMIT $perPage OFFSET $offset
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Get categories for filter
$stmt = $pdo->query("SELECT id, name FROM categories ORDER BY name");
$categories = $stmt->fetchAll();

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Produk - Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .sidebar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .product-img-table {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 8px;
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
                    <a class="nav-link active" href="manage_products.php">
                        <i class="bi bi-box-seam"></i> Kelola Produk
                    </a>
                    <a class="nav-link" href="add_product.php">
                        <i class="bi bi-plus-circle"></i> Tambah Produk
                    </a>
                    <a class="nav-link" href="orders.php">
                        <i class="bi bi-bag-check"></i> Pesanan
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
                        <h4 class="mb-0">Kelola Produk</h4>
                        <small class="text-muted">Total: <?= $totalProducts ?> produk</small>
                    </div>
                    <a href="add_product.php" class="btn btn-primary">
                        <i class="bi bi-plus-lg"></i> Tambah Produk
                    </a>
                </div>

                <?php if ($flash): ?>
                    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">
                        <?= e($flash['message']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Search & Filter -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" action="" class="row g-3">
                            <div class="col-md-4">
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                                    <input type="text" class="form-control" name="search"
                                           value="<?= e($search) ?>" placeholder="Cari produk...">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="category">
                                    <option value="">Semua Kategori</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= $cat['id'] ?>"
                                            <?= $categoryFilter == $cat['id'] ? 'selected' : '' ?>>
                                            <?= e($cat['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="status">
                                    <option value="">Semua Status</option>
                                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                                    <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-outline-primary w-100">
                                    <i class="bi bi-filter"></i> Filter
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Products Table -->
                <div class="card shadow-sm">
                    <div class="card-body p-0">
                        <?php if (empty($products)): ?>
                            <div class="text-center py-5">
                                <i class="bi bi-inbox text-muted" style="font-size: 4rem;"></i>
                                <h5 class="mt-3">Belum ada produk</h5>
                                <p class="text-muted">Mulai tambahkan produk pertama Anda</p>
                                <a href="add_product.php" class="btn btn-primary">
                                    <i class="bi bi-plus-lg"></i> Tambah Produk
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th style="width: 80px;">Gambar</th>
                                            <th>Nama Produk</th>
                                            <th>Kategori</th>
                                            <th>Harga</th>
                                            <th>Stok</th>
                                            <th>Status</th>
                                            <th style="width: 150px;">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($products as $product): ?>
                                            <tr>
                                                <td>
                                                    <?php if ($product['image'] && file_exists('../assets/uploads/' . $product['image'])): ?>
                                                        <img src="../assets/uploads/<?= e($product['image']) ?>"
                                                             alt="<?= e($product['name']) ?>"
                                                             class="product-img">
                                                    <?php else: ?>
                                                        <div class="product-img bg-secondary d-flex align-items-center justify-content-center">
                                                            <i class="bi bi-image text-white"></i>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <strong><?= e($product['name']) ?></strong>
                                                    <br>
                                                    <small class="text-muted">
                                                        <?= e(substr($product['description'], 0, 50)) ?>...
                                                    </small>
                                                </td>
                                                <td><?= e($product['category_name'] ?? '-') ?></td>
                                                <td><?= formatRupiah($product['price']) ?></td>
                                                <td>
                                                    <?php if ($product['stock'] < 10): ?>
                                                        <span class="badge bg-danger"><?= $product['stock'] ?></span>
                                                    <?php elseif ($product['stock'] < 50): ?>
                                                        <span class="badge bg-warning text-dark"><?= $product['stock'] ?></span>
                                                    <?php else: ?>
                                                        <span class="badge bg-success"><?= $product['stock'] ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($product['status'] === 'active'): ?>
                                                        <span class="badge bg-success badge-status">Active</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary badge-status">Inactive</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="btn-group" role="group">
                                                        <a href="edit_product.php?id=<?= $product['id'] ?>"
                                                           class="btn btn-sm btn-outline-primary" title="Edit Produk">
                                                            <i class="bi bi-pencil"></i>
                                                        </a>
                                                        <?php if ($product['status'] === 'active'): ?>
                                                            <button type="button" class="btn btn-sm btn-outline-danger"
                                                                    title="Nonaktifkan Produk"
                                                                    onclick="confirmDelete(<?= $product['id'] ?>, '<?= e(addslashes($product['name'])) ?>')">
                                                                <i class="bi bi-trash"></i>
                                                            </button>
                                                        <?php else: ?>
                                                            <button type="button" class="btn btn-sm btn-outline-success"
                                                                    title="Aktifkan Kembali"
                                                                    onclick="confirmReactivate(<?= $product['id'] ?>, '<?= e(addslashes($product['name'])) ?>')">
                                                                <i class="bi bi-arrow-clockwise"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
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
                                        Menampilkan <?= $offset + 1 ?> - <?= min($offset + $perPage, $totalProducts) ?>
                                        dari <?= $totalProducts ?> produk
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

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-exclamation-triangle text-danger"></i> Konfirmasi Nonaktifkan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="delete_product.php">
                    <?= csrfField() ?>
                    <input type="hidden" name="product_id" id="deleteProductId">
                    <input type="hidden" name="action" value="delete">
                    <div class="modal-body">
                        <p>Anda yakin ingin menonaktifkan produk <strong id="deleteProductName"></strong>?</p>
                        <p class="text-muted small mb-0">
                            <i class="bi bi-info-circle"></i> Produk akan dinonaktifkan dan tidak akan tampil di marketplace.
                            Anda dapat mengaktifkannya kembali nanti.
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="bi bi-trash"></i> Nonaktifkan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Reactivate Confirmation Modal -->
    <div class="modal fade" id="reactivateModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-arrow-clockwise text-success"></i> Konfirmasi Aktifkan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="delete_product.php">
                    <?= csrfField() ?>
                    <input type="hidden" name="product_id" id="reactivateProductId">
                    <input type="hidden" name="action" value="reactivate">
                    <div class="modal-body">
                        <p>Anda yakin ingin mengaktifkan kembali produk <strong id="reactivateProductName"></strong>?</p>
                        <p class="text-muted small mb-0">
                            <i class="bi bi-info-circle"></i> Produk akan kembali aktif dan tampil di marketplace.
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success">
                            <i class="bi bi-check-circle"></i> Aktifkan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('show');
            document.querySelector('.sidebar-overlay').classList.toggle('show');
        }

        function confirmDelete(productId, productName) {
            document.getElementById('deleteProductId').value = productId;
            document.getElementById('deleteProductName').textContent = productName;
            new bootstrap.Modal(document.getElementById('deleteModal')).show();
        }

        function confirmReactivate(productId, productName) {
            document.getElementById('reactivateProductId').value = productId;
            document.getElementById('reactivateProductName').textContent = productName;
            new bootstrap.Modal(document.getElementById('reactivateModal')).show();
        }
    </script>
</body>
</html>
