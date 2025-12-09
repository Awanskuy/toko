<?php
/**
 * Buyer Home / Browse Products
 * Halaman utama untuk buyer melihat produk
 */

require_once '../config/database.php';

// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$pdo = getDBConnection();

// Pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Search & Filter
$search = trim($_GET['search'] ?? '');
$categoryFilter = $_GET['category'] ?? '';
$sortBy = $_GET['sort'] ?? 'newest';

// Build base conditions
$whereConditions = ["p.status = 'active'", "p.stock > 0"];
$params = [];

if (!empty($search)) {
    $whereConditions[] = "(p.name LIKE ? OR p.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($categoryFilter)) {
    $whereConditions[] = "p.category_id = ?";
    $params[] = $categoryFilter;
}

$whereClause = implode(' AND ', $whereConditions);

// Sort options
$orderBy = match($sortBy) {
    'price_low' => 'p.price ASC',
    'price_high' => 'p.price DESC',
    'name' => 'p.name ASC',
    default => 'p.created_at DESC'
};

// Count total products
$countSql = "SELECT COUNT(*) FROM products p WHERE $whereClause";
$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$totalProducts = $stmt->fetchColumn();
$totalPages = ceil($totalProducts / $perPage);

// Get products
$sql = "
    SELECT
        p.id as product_id,
        p.name,
        p.description,
        p.image,
        p.price,
        p.stock,
        c.name as category_name,
        u.full_name as seller_name,
        p.created_at
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    JOIN users u ON p.seller_id = u.id
    WHERE $whereClause
    ORDER BY $orderBy
    LIMIT $perPage OFFSET $offset
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Get categories for filter
$stmt = $pdo->query("SELECT id, name FROM categories ORDER BY name");
$categories = $stmt->fetchAll();

// Cart count
$cartCount = array_sum(array_column($_SESSION['cart'], 'qty'));

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Marketplace - Belanja Online</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="bi bi-shop"></i> Marketplace
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="index.php">
                            <i class="bi bi-house"></i> Home
                        </a>
                    </li>
                    <?php if (isLoggedIn()): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="my_orders.php">
                                <i class="bi bi-bag"></i> Pesanan Saya
                            </a>
                        </li>
                    <?php endif; ?>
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
                    <?php if (isLoggedIn()): ?>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                                <i class="bi bi-person-circle"></i> <?= e($_SESSION['full_name']) ?>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><span class="dropdown-item-text text-muted small"><?= e($_SESSION['email']) ?></span></li>
                                <li><hr class="dropdown-divider"></li>
                                <?php if ($_SESSION['role'] === 'seller'): ?>
                                    <li><a class="dropdown-item" href="../seller/dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard Seller</a></li>
                                <?php endif; ?>
                                <li><a class="dropdown-item" href="my_orders.php"><i class="bi bi-bag"></i> Pesanan Saya</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item text-danger" href="../auth/logout.php"><i class="bi bi-box-arrow-left"></i> Logout</a></li>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link" href="../auth/login.php">
                                <i class="bi bi-box-arrow-in-right"></i> Login
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="btn btn-outline-light btn-sm ms-2" href="../auth/register.php">
                                Daftar
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <div class="hero-section">
        <div class="container text-center">
            <h1><i class="bi bi-shop"></i> Selamat Datang di Marketplace</h1>
            <p class="lead mb-4">Temukan produk terbaik dari seller dan reseller terpercaya</p>

            <!-- Search Bar -->
            <form method="GET" action="" class="row justify-content-center">
                <div class="col-md-6">
                    <div class="input-group input-group-lg">
                        <input type="text" class="form-control" name="search"
                               value="<?= e($search) ?>" placeholder="Cari produk...">
                        <button class="btn btn-light" type="submit">
                            <i class="bi bi-search"></i>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="container pb-5">
        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Filter Bar -->
        <div class="card mb-4 filter-bar">
            <div class="card-body">
                <form method="GET" action="" class="row g-2 g-md-3 align-items-center">
                    <?php if (!empty($search)): ?>
                        <input type="hidden" name="search" value="<?= e($search) ?>">
                    <?php endif; ?>

                    <div class="col-6 col-md-4">
                        <select class="form-select" name="category">
                            <option value="">Semua Kategori</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>" <?= $categoryFilter == $cat['id'] ? 'selected' : '' ?>>
                                    <?= e($cat['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-6 col-md-4">
                        <select class="form-select" name="sort">
                            <option value="newest" <?= $sortBy === 'newest' ? 'selected' : '' ?>>Terbaru</option>
                            <option value="price_low" <?= $sortBy === 'price_low' ? 'selected' : '' ?>>Harga Terendah</option>
                            <option value="price_high" <?= $sortBy === 'price_high' ? 'selected' : '' ?>>Harga Tertinggi</option>
                            <option value="name" <?= $sortBy === 'name' ? 'selected' : '' ?>>Nama A-Z</option>
                        </select>
                    </div>

                    <div class="col-6 col-md-2">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-filter"></i> <span class="d-none d-md-inline">Filter</span>
                        </button>
                    </div>

                    <div class="col-6 col-md-2">
                        <a href="index.php" class="btn btn-outline-secondary w-100">
                            <i class="bi bi-x-lg d-md-none"></i><span class="d-none d-md-inline">Reset</span>
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Results Info -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <p class="text-muted mb-0">
                Menampilkan <?= count($products) ?> dari <?= $totalProducts ?> produk
                <?php if (!empty($search)): ?>
                    untuk "<strong><?= e($search) ?></strong>"
                <?php endif; ?>
            </p>
        </div>

        <!-- Products Grid -->
        <?php if (empty($products)): ?>
            <div class="card">
                <div class="card-body text-center py-5">
                    <i class="bi bi-inbox text-muted" style="font-size: 4rem;"></i>
                    <h5 class="mt-3">Tidak ada produk ditemukan</h5>
                    <p class="text-muted">Coba ubah filter pencarian Anda</p>
                    <a href="index.php" class="btn btn-primary">Lihat Semua Produk</a>
                </div>
            </div>
        <?php else: ?>
            <div class="row">
                <?php foreach ($products as $product): ?>
                    <div class="col-md-4 col-lg-3 mb-4">
                        <div class="card product-card shadow-sm h-100">
                            <?php if ($product['image'] && file_exists('../assets/uploads/' . $product['image'])): ?>
                                <img src="../assets/uploads/<?= e($product['image']) ?>"
                                     class="card-img-top product-img" alt="<?= e($product['name']) ?>">
                            <?php else: ?>
                                <div class="product-img-placeholder">
                                    <i class="bi bi-image text-muted" style="font-size: 3rem;"></i>
                                </div>
                            <?php endif; ?>

                            <div class="card-body">
                                <span class="badge bg-secondary mb-2">
                                    <?= e($product['category_name'] ?? 'Uncategorized') ?>
                                </span>
                                <h6 class="card-title"><?= e($product['name']) ?></h6>
                                <p class="text-muted small mb-2">
                                    <i class="bi bi-shop"></i> <?= e($product['seller_name']) ?>
                                </p>
                                <h5 class="text-success mb-2"><?= formatRupiah($product['price']) ?></h5>
                                <small class="text-muted">
                                    <i class="bi bi-box"></i> Stok: <?= $product['stock'] ?>
                                </small>
                            </div>

                            <div class="card-footer bg-white border-0 pt-0">
                                <a href="product_detail.php?id=<?= $product['product_id'] ?>" class="btn btn-outline-primary w-100">
                                    <i class="bi bi-eye"></i> Lihat Detail
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <nav class="mt-4">
                    <ul class="pagination justify-content-center">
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
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Footer -->
    <footer class="bg-dark text-white py-4 mt-5">
        <div class="container text-center">
            <p class="mb-0">&copy; <?= date('Y') ?> Marketplace UAS. All rights reserved.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
