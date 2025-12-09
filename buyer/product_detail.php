<?php
/**
 * Product Detail Page
 * Halaman detail produk dan tambah ke keranjang
 */

require_once '../config/database.php';

// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$pdo = getDBConnection();

// Get parameters
$product_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$source = $_GET['source'] ?? 'seller';
$reseller_id = isset($_GET['reseller_id']) ? (int)$_GET['reseller_id'] : null;

if (!$product_id) {
    setFlashMessage('error', 'Produk tidak ditemukan.');
    redirect('index.php');
}

// Get product details
$stmt = $pdo->prepare("
    SELECT p.*, c.name as category_name, u.full_name as seller_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    JOIN users u ON p.seller_id = u.id
    WHERE p.id = ? AND p.status = 'active'
");
$stmt->execute([$product_id]);
$product = $stmt->fetch();

if (!$product) {
    setFlashMessage('error', 'Produk tidak ditemukan atau tidak tersedia.');
    redirect('index.php');
}

// If source is reseller, get reseller info and markup price
$reseller = null;
$displayPrice = $product['price'];

if ($source === 'reseller' && $reseller_id) {
    $stmt = $pdo->prepare("
        SELECT rp.*, u.full_name as reseller_name
        FROM reseller_products rp
        JOIN users u ON rp.reseller_id = u.id
        WHERE rp.product_id = ? AND rp.reseller_id = ? AND rp.status = 'active'
    ");
    $stmt->execute([$product_id, $reseller_id]);
    $reseller = $stmt->fetch();

    if ($reseller) {
        $displayPrice = $reseller['markup_price'];
    } else {
        // Reseller not found, fall back to seller
        $source = 'seller';
        $reseller_id = null;
    }
}

// Process add to cart
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_cart'])) {
    // CSRF validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid CSRF token.';
    } else {
        $qty = isset($_POST['qty']) ? (int)$_POST['qty'] : 1;

        if ($qty < 1) {
            $errors[] = 'Jumlah minimal 1.';
        } elseif ($qty > $product['stock']) {
            $errors[] = 'Jumlah melebihi stok tersedia (' . $product['stock'] . ').';
        }

        if (empty($errors)) {
            // Create unique cart key based on product + source + reseller
            $cartKey = $product_id . '_' . $source;
            if ($source === 'reseller' && $reseller_id) {
                $cartKey .= '_' . $reseller_id;
            }

            // Check if already in cart
            $found = false;
            foreach ($_SESSION['cart'] as &$item) {
                $itemKey = $item['product_id'] . '_' . $item['source'];
                if ($item['source'] === 'reseller' && $item['reseller_id']) {
                    $itemKey .= '_' . $item['reseller_id'];
                }

                if ($itemKey === $cartKey) {
                    // Check total qty doesn't exceed stock
                    $newQty = $item['qty'] + $qty;
                    if ($newQty > $product['stock']) {
                        $errors[] = 'Total jumlah di keranjang melebihi stok tersedia.';
                    } else {
                        $item['qty'] = $newQty;
                        $found = true;
                    }
                    break;
                }
            }
            unset($item);

            if (empty($errors) && !$found) {
                // Add new item
                $_SESSION['cart'][] = [
                    'product_id' => $product_id,
                    'source' => $source,
                    'reseller_id' => $source === 'reseller' ? $reseller_id : null,
                    'qty' => $qty,
                    'price' => $displayPrice,
                    'name' => $product['name'],
                    'image' => $product['image']
                ];
            }

            if (empty($errors)) {
                setFlashMessage('success', 'Produk berhasil ditambahkan ke keranjang!');
                redirect('cart.php');
            }
        }
    }
}

// Cart count
$cartCount = array_sum(array_column($_SESSION['cart'], 'qty'));

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($product['name']) ?> - Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .product-main-img {
            max-height: 400px;
            object-fit: contain;
            border-radius: 15px;
            background: #f8f9fa;
        }
        .product-img-placeholder {
            height: 400px;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 15px;
        }
        .cart-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            font-size: 10px;
        }
        .qty-input {
            width: 100px;
        }
    </style>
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
                        <a class="nav-link" href="index.php">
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
                                <li><a class="dropdown-item" href="my_orders.php"><i class="bi bi-bag"></i> Pesanan Saya</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item text-danger" href="../auth/logout.php"><i class="bi bi-box-arrow-left"></i> Logout</a></li>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link" href="../auth/login.php">Login</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container py-4">
        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb" class="mb-4">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><?= e($product['category_name'] ?? 'Produk') ?></li>
                <li class="breadcrumb-item active"><?= e($product['name']) ?></li>
            </ol>
        </nav>

        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <ul class="mb-0">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="row">
            <!-- Product Image -->
            <div class="col-lg-5 mb-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-3">
                        <?php if ($product['image'] && file_exists('../assets/uploads/' . $product['image'])): ?>
                            <img src="../assets/uploads/<?= e($product['image']) ?>"
                                 alt="<?= e($product['name']) ?>"
                                 class="img-fluid product-main-img w-100">
                        <?php else: ?>
                            <div class="product-img-placeholder">
                                <i class="bi bi-image text-muted" style="font-size: 5rem;"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Product Info -->
            <div class="col-lg-7">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <!-- Badges -->
                        <div class="mb-2">
                            <span class="badge bg-secondary"><?= e($product['category_name'] ?? 'Uncategorized') ?></span>
                            <span class="badge <?= $source === 'reseller' ? 'bg-success' : 'bg-primary' ?>">
                                <?= $source === 'reseller' ? 'Reseller' : 'Seller' ?>
                            </span>
                        </div>

                        <h2><?= e($product['name']) ?></h2>

                        <!-- Seller/Reseller Info -->
                        <p class="text-muted mb-3">
                            <?php if ($source === 'reseller' && $reseller): ?>
                                <i class="bi bi-person"></i> Dijual oleh: <strong><?= e($reseller['reseller_name']) ?></strong>
                                <br>
                                <small><i class="bi bi-shop"></i> Produk dari: <?= e($product['seller_name']) ?></small>
                            <?php else: ?>
                                <i class="bi bi-shop"></i> Seller: <strong><?= e($product['seller_name']) ?></strong>
                            <?php endif; ?>
                        </p>

                        <!-- Price -->
                        <div class="mb-4">
                            <h3 class="text-success mb-1"><?= formatRupiah($displayPrice) ?></h3>
                            <?php if ($source === 'reseller' && $displayPrice > $product['price']): ?>
                                <small class="text-muted">
                                    <del><?= formatRupiah($product['price']) ?></del>
                                    <span class="text-muted ms-1">(Harga asli)</span>
                                </small>
                            <?php endif; ?>
                        </div>

                        <!-- Stock -->
                        <p class="mb-3">
                            <i class="bi bi-box"></i> Stok:
                            <?php if ($product['stock'] > 10): ?>
                                <span class="badge bg-success"><?= $product['stock'] ?> tersedia</span>
                            <?php elseif ($product['stock'] > 0): ?>
                                <span class="badge bg-warning text-dark"><?= $product['stock'] ?> tersisa</span>
                            <?php else: ?>
                                <span class="badge bg-danger">Habis</span>
                            <?php endif; ?>
                        </p>

                        <hr>

                        <!-- Description -->
                        <h5>Deskripsi Produk</h5>
                        <p class="text-muted"><?= nl2br(e($product['description'])) ?></p>

                        <hr>

                        <!-- Add to Cart Form -->
                        <?php if ($product['stock'] > 0): ?>
                            <form method="POST" action="" class="mb-3">
                                <?= csrfField() ?>

                                <div class="row align-items-center">
                                    <div class="col-auto">
                                        <label for="qty" class="form-label mb-0">Jumlah:</label>
                                    </div>
                                    <div class="col-auto">
                                        <div class="input-group qty-input">
                                            <button type="button" class="btn btn-outline-secondary" onclick="decreaseQty()">-</button>
                                            <input type="number" class="form-control text-center" id="qty" name="qty"
                                                   value="1" min="1" max="<?= $product['stock'] ?>">
                                            <button type="button" class="btn btn-outline-secondary" onclick="increaseQty()">+</button>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <small class="text-muted">(max: <?= $product['stock'] ?>)</small>
                                    </div>
                                </div>

                                <div class="d-grid gap-2 mt-4">
                                    <button type="submit" name="add_to_cart" class="btn btn-primary btn-lg">
                                        <i class="bi bi-cart-plus"></i> Tambah ke Keranjang
                                    </button>
                                    <a href="index.php" class="btn btn-outline-secondary">
                                        <i class="bi bi-arrow-left"></i> Lanjut Belanja
                                    </a>
                                </div>
                            </form>
                        <?php else: ?>
                            <div class="alert alert-warning">
                                <i class="bi bi-exclamation-triangle"></i> Produk ini sedang tidak tersedia.
                            </div>
                            <a href="index.php" class="btn btn-outline-primary">
                                <i class="bi bi-arrow-left"></i> Kembali ke Beranda
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="bg-dark text-white py-4 mt-5">
        <div class="container text-center">
            <p class="mb-0">&copy; <?= date('Y') ?> Marketplace UAS. All rights reserved.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const maxStock = <?= $product['stock'] ?>;

        function increaseQty() {
            const input = document.getElementById('qty');
            let val = parseInt(input.value) || 1;
            if (val < maxStock) {
                input.value = val + 1;
            }
        }

        function decreaseQty() {
            const input = document.getElementById('qty');
            let val = parseInt(input.value) || 1;
            if (val > 1) {
                input.value = val - 1;
            }
        }

        document.getElementById('qty').addEventListener('change', function() {
            let val = parseInt(this.value) || 1;
            if (val < 1) val = 1;
            if (val > maxStock) val = maxStock;
            this.value = val;
        });
    </script>
</body>
</html>
