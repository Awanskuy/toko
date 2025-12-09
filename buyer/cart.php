<?php
/**
 * Shopping Cart Page
 * Halaman keranjang belanja
 */

require_once '../config/database.php';

// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$pdo = getDBConnection();

// Process cart actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', 'Invalid CSRF token.');
        redirect('cart.php');
    }

    // Update quantities
    if (isset($_POST['update_cart']) && isset($_POST['quantities'])) {
        foreach ($_POST['quantities'] as $index => $qty) {
            $qty = (int)$qty;
            if (isset($_SESSION['cart'][$index])) {
                if ($qty <= 0) {
                    // Remove item
                    unset($_SESSION['cart'][$index]);
                } else {
                    // Verify stock
                    $product_id = $_SESSION['cart'][$index]['product_id'];
                    $stmt = $pdo->prepare("SELECT stock FROM products WHERE id = ?");
                    $stmt->execute([$product_id]);
                    $product = $stmt->fetch();

                    if ($product && $qty <= $product['stock']) {
                        $_SESSION['cart'][$index]['qty'] = $qty;
                    } else {
                        setFlashMessage('error', 'Jumlah melebihi stok tersedia.');
                    }
                }
            }
        }
        // Re-index array
        $_SESSION['cart'] = array_values($_SESSION['cart']);
        setFlashMessage('success', 'Keranjang berhasil diperbarui.');
        redirect('cart.php');
    }

    // Remove item
    if (isset($_POST['remove_item'])) {
        $index = (int)$_POST['remove_item'];
        if (isset($_SESSION['cart'][$index])) {
            unset($_SESSION['cart'][$index]);
            $_SESSION['cart'] = array_values($_SESSION['cart']);
            setFlashMessage('success', 'Produk berhasil dihapus dari keranjang.');
        }
        redirect('cart.php');
    }

    // Clear cart
    if (isset($_POST['clear_cart'])) {
        $_SESSION['cart'] = [];
        setFlashMessage('success', 'Keranjang berhasil dikosongkan.');
        redirect('cart.php');
    }
}

// Verify cart items and update prices/stock
$cartItems = [];
$total = 0;
$hasError = false;

foreach ($_SESSION['cart'] as $index => &$item) {
    // Get current product data
    $stmt = $pdo->prepare("
        SELECT p.*, c.name as category_name
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.id = ?
    ");
    $stmt->execute([$item['product_id']]);
    $product = $stmt->fetch();

    if (!$product || $product['status'] !== 'active') {
        // Product no longer available
        $item['error'] = 'Produk tidak tersedia';
        $hasError = true;
        continue;
    }

    // Update item with current data
    $item['name'] = $product['name'];
    $item['image'] = $product['image'];
    $item['stock'] = $product['stock'];
    $item['category'] = $product['category_name'];

    // Get price based on source
    if ($item['source'] === 'reseller' && $item['reseller_id']) {
        $stmt = $pdo->prepare("
            SELECT rp.markup_price, u.full_name as reseller_name
            FROM reseller_products rp
            JOIN users u ON rp.reseller_id = u.id
            WHERE rp.product_id = ? AND rp.reseller_id = ? AND rp.status = 'active'
        ");
        $stmt->execute([$item['product_id'], $item['reseller_id']]);
        $reseller = $stmt->fetch();

        if ($reseller) {
            $item['price'] = $reseller['markup_price'];
            $item['seller_name'] = $reseller['reseller_name'];
        } else {
            // Reseller product no longer available
            $item['error'] = 'Produk reseller tidak tersedia';
            $hasError = true;
            continue;
        }
    } else {
        // Get seller name
        $stmt = $pdo->prepare("SELECT full_name FROM users WHERE id = ?");
        $stmt->execute([$product['seller_id']]);
        $seller = $stmt->fetch();
        $item['seller_name'] = $seller['full_name'] ?? 'Unknown';
    }

    // Check stock
    if ($item['qty'] > $product['stock']) {
        $item['qty'] = $product['stock'];
        if ($product['stock'] == 0) {
            $item['error'] = 'Stok habis';
            $hasError = true;
        } else {
            $item['warning'] = 'Jumlah disesuaikan dengan stok tersedia';
        }
    }

    $item['subtotal'] = $item['price'] * $item['qty'];
    $total += $item['subtotal'];

    $cartItems[] = $item;
}
unset($item);

// Update session cart with verified data
$_SESSION['cart'] = $cartItems;

// Cart count
$cartCount = array_sum(array_column($_SESSION['cart'], 'qty'));

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Keranjang Belanja - Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .cart-img {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 10px;
        }
        .cart-img-placeholder {
            width: 80px;
            height: 80px;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
        }
        .qty-input {
            width: 80px;
        }
        @media (max-width: 767.98px) {
            .cart-img, .cart-img-placeholder {
                width: 60px;
                height: 60px;
            }
            .table td, .table th {
                padding: 8px;
                font-size: 0.85rem;
            }
            .qty-input {
                width: 60px;
            }
        }
        @media (max-width: 575.98px) {
            .cart-img, .cart-img-placeholder {
                width: 50px;
                height: 50px;
            }
            .table-responsive {
                font-size: 0.8rem;
            }
            .hide-mobile {
                display: none !important;
            }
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
                        <a class="nav-link active position-relative" href="cart.php">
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
        <h2 class="mb-4"><i class="bi bi-cart3"></i> Keranjang Belanja</h2>

        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (empty($cartItems)): ?>
            <div class="card">
                <div class="card-body text-center py-5">
                    <i class="bi bi-cart-x text-muted" style="font-size: 4rem;"></i>
                    <h4 class="mt-3">Keranjang Kosong</h4>
                    <p class="text-muted">Anda belum menambahkan produk apapun ke keranjang.</p>
                    <a href="index.php" class="btn btn-primary">
                        <i class="bi bi-shop"></i> Mulai Belanja
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="row">
                <!-- Cart Items -->
                <div class="col-lg-8 mb-4">
                    <form method="POST" action="">
                        <?= csrfField() ?>

                        <div class="card shadow-sm">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><?= count($cartItems) ?> Produk</h5>
                                <button type="submit" name="clear_cart" class="btn btn-sm btn-outline-danger"
                                        onclick="return confirm('Yakin ingin mengosongkan keranjang?')">
                                    <i class="bi bi-trash"></i> Kosongkan
                                </button>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 100px;">Produk</th>
                                                <th>Detail</th>
                                                <th class="text-center" style="width: 120px;">Harga</th>
                                                <th class="text-center" style="width: 120px;">Jumlah</th>
                                                <th class="text-end" style="width: 120px;">Subtotal</th>
                                                <th style="width: 50px;"></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($cartItems as $index => $item): ?>
                                                <tr <?= isset($item['error']) ? 'class="table-danger"' : '' ?>>
                                                    <td>
                                                        <?php if ($item['image'] && file_exists('../assets/uploads/' . $item['image'])): ?>
                                                            <img src="../assets/uploads/<?= e($item['image']) ?>"
                                                                 alt="<?= e($item['name']) ?>"
                                                                 class="cart-img">
                                                        <?php else: ?>
                                                            <div class="cart-img-placeholder">
                                                                <i class="bi bi-image text-muted"></i>
                                                            </div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <strong><?= e($item['name']) ?></strong>
                                                        <br>
                                                        <small class="text-muted">
                                                            <?= $item['source'] === 'reseller' ? 'Reseller' : 'Seller' ?>:
                                                            <?= e($item['seller_name']) ?>
                                                        </small>
                                                        <?php if (isset($item['error'])): ?>
                                                            <br>
                                                            <span class="badge bg-danger"><?= e($item['error']) ?></span>
                                                        <?php elseif (isset($item['warning'])): ?>
                                                            <br>
                                                            <span class="badge bg-warning text-dark"><?= e($item['warning']) ?></span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-center">
                                                        <?= formatRupiah($item['price']) ?>
                                                    </td>
                                                    <td class="text-center">
                                                        <?php if (!isset($item['error'])): ?>
                                                            <input type="number" class="form-control form-control-sm qty-input text-center mx-auto"
                                                                   name="quantities[<?= $index ?>]"
                                                                   value="<?= $item['qty'] ?>"
                                                                   min="1" max="<?= $item['stock'] ?>">
                                                        <?php else: ?>
                                                            <input type="hidden" name="quantities[<?= $index ?>]" value="0">
                                                            <span class="text-muted">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-end">
                                                        <?php if (!isset($item['error'])): ?>
                                                            <strong><?= formatRupiah($item['subtotal']) ?></strong>
                                                        <?php else: ?>
                                                            <span class="text-muted">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <button type="submit" name="remove_item" value="<?= $index ?>"
                                                                class="btn btn-sm btn-outline-danger"
                                                                title="Hapus">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="card-footer bg-white">
                                <div class="d-flex justify-content-between">
                                    <a href="index.php" class="btn btn-outline-secondary">
                                        <i class="bi bi-arrow-left"></i> Lanjut Belanja
                                    </a>
                                    <button type="submit" name="update_cart" class="btn btn-primary">
                                        <i class="bi bi-arrow-clockwise"></i> Update Keranjang
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Order Summary -->
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white">
                            <h5 class="mb-0">Ringkasan Pesanan</h5>
                        </div>
                        <div class="card-body">
                            <div class="d-flex justify-content-between mb-2">
                                <span>Subtotal (<?= $cartCount ?> item)</span>
                                <span><?= formatRupiah($total) ?></span>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span>Ongkos Kirim</span>
                                <span class="text-success">Gratis</span>
                            </div>
                            <hr>
                            <div class="d-flex justify-content-between mb-3">
                                <strong>Total</strong>
                                <strong class="text-success fs-5"><?= formatRupiah($total) ?></strong>
                            </div>

                            <?php if ($hasError): ?>
                                <div class="alert alert-warning small">
                                    <i class="bi bi-exclamation-triangle"></i>
                                    Ada produk yang tidak tersedia. Silakan hapus atau update keranjang terlebih dahulu.
                                </div>
                            <?php endif; ?>

                            <?php if (isLoggedIn()): ?>
                                <a href="checkout.php" class="btn btn-success w-100 btn-lg <?= $hasError ? 'disabled' : '' ?>">
                                    <i class="bi bi-credit-card"></i> Checkout
                                </a>
                            <?php else: ?>
                                <div class="alert alert-info small mb-3">
                                    <i class="bi bi-info-circle"></i>
                                    Silakan login terlebih dahulu untuk checkout.
                                </div>
                                <a href="../auth/login.php" class="btn btn-primary w-100">
                                    <i class="bi bi-box-arrow-in-right"></i> Login untuk Checkout
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Info -->
                    <div class="card mt-3">
                        <div class="card-body small text-muted">
                            <p class="mb-2"><i class="bi bi-shield-check text-success"></i> Pembayaran Aman</p>
                            <p class="mb-2"><i class="bi bi-truck text-primary"></i> Pengiriman Cepat</p>
                            <p class="mb-0"><i class="bi bi-headset text-info"></i> Layanan Pelanggan 24/7</p>
                        </div>
                    </div>
                </div>
            </div>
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
