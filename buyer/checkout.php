<?php
/**
 * Checkout Page
 * Halaman checkout dan pembuatan pesanan
 */

require_once '../config/database.php';

// Must be logged in
if (!isLoggedIn()) {
    setFlashMessage('error', 'Silakan login terlebih dahulu.');
    redirect('../auth/login.php');
}

// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Cart must not be empty
if (empty($_SESSION['cart'])) {
    setFlashMessage('error', 'Keranjang belanja kosong.');
    redirect('cart.php');
}

$pdo = getDBConnection();
$buyer_id = $_SESSION['user_id'];

// Get user info for pre-fill
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$buyer_id]);
$user = $stmt->fetch();

// Verify cart items and calculate total
$cartItems = [];
$total = 0;
$hasError = false;

foreach ($_SESSION['cart'] as $index => &$item) {
    // Get current product data
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND status = 'active'");
    $stmt->execute([$item['product_id']]);
    $product = $stmt->fetch();

    if (!$product || $product['stock'] < $item['qty']) {
        $hasError = true;
        continue;
    }

    // Update item
    $item['name'] = $product['name'];
    $item['image'] = $product['image'];
    $item['stock'] = $product['stock'];
    $item['seller_id'] = $product['seller_id'];

    // Get seller name
    $stmt = $pdo->prepare("SELECT full_name FROM users WHERE id = ?");
    $stmt->execute([$product['seller_id']]);
    $seller = $stmt->fetch();
    $item['seller_name'] = $seller['full_name'] ?? 'Unknown';

    $item['subtotal'] = $item['price'] * $item['qty'];
    $total += $item['subtotal'];
    $cartItems[] = $item;
}
unset($item);

if ($hasError || empty($cartItems)) {
    setFlashMessage('error', 'Beberapa produk tidak tersedia. Silakan periksa keranjang Anda.');
    redirect('cart.php');
}

$_SESSION['cart'] = $cartItems;

$errors = [];

// Process checkout
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid CSRF token.';
    } else {
        $shipping_address = trim($_POST['shipping_address'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        // Validation
        if (empty($shipping_address)) {
            $errors[] = 'Alamat pengiriman wajib diisi.';
        } elseif (strlen($shipping_address) < 20) {
            $errors[] = 'Alamat pengiriman terlalu pendek (minimal 20 karakter).';
        }

        if (empty($phone)) {
            $errors[] = 'Nomor telepon wajib diisi.';
        }

        // Re-verify stock before creating order
        if (empty($errors)) {
            foreach ($cartItems as $item) {
                $stmt = $pdo->prepare("SELECT stock FROM products WHERE id = ? AND status = 'active'");
                $stmt->execute([$item['product_id']]);
                $product = $stmt->fetch();

                if (!$product || $product['stock'] < $item['qty']) {
                    $errors[] = 'Stok produk "' . $item['name'] . '" tidak mencukupi.';
                }
            }
        }

        // Create order
        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                // Generate order number
                $orderNumber = 'ORD-' . date('Ymd') . '-' . rand(10000, 99999);

                // Full shipping address with phone
                $fullAddress = $shipping_address . "\n\nTelp: " . $phone;
                if (!empty($notes)) {
                    $fullAddress .= "\nCatatan: " . $notes;
                }

                // Insert order with waiting_payment status
                $stmt = $pdo->prepare("
                    INSERT INTO orders (buyer_id, order_number, total_amount, status, escrow_status, shipping_address, created_at)
                    VALUES (?, ?, ?, 'waiting_payment', 'pending', ?, NOW())
                ");
                $stmt->execute([$buyer_id, $orderNumber, $total, $fullAddress]);
                $order_id = $pdo->lastInsertId();

                // Insert order items and update stock
                foreach ($cartItems as $item) {
                    // Insert order item
                    $stmt = $pdo->prepare("
                        INSERT INTO order_items (order_id, product_id, quantity, price, subtotal)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $order_id,
                        $item['product_id'],
                        $item['qty'],
                        $item['price'],
                        $item['subtotal']
                    ]);

                    // Update stock
                    $stmt = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
                    $stmt->execute([$item['qty'], $item['product_id']]);
                }

                $pdo->commit();

                // Clear cart
                $_SESSION['cart'] = [];

                setFlashMessage('success', 'Pesanan berhasil dibuat! Silakan upload bukti pembayaran.');
                redirect('payment.php?order_id=' . $order_id);

            } catch (Exception $e) {
                $pdo->rollBack();
                $errors[] = 'Terjadi kesalahan saat membuat pesanan. Silakan coba lagi.';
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
    <title>Checkout - Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .cart-img {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 8px;
        }
        .cart-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            font-size: 10px;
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
                        <a class="nav-link" href="index.php">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="my_orders.php">Pesanan Saya</a>
                    </li>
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
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                            <i class="bi bi-person-circle"></i> <?= e($_SESSION['full_name']) ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="my_orders.php">Pesanan Saya</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="../auth/logout.php">Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container py-4">
        <h2 class="mb-4"><i class="bi bi-credit-card"></i> Checkout</h2>

        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <strong><i class="bi bi-exclamation-triangle"></i> Terjadi Kesalahan:</strong>
                <ul class="mb-0 mt-2">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="" novalidate>
            <?= csrfField() ?>

            <div class="row">
                <!-- Shipping Info -->
                <div class="col-lg-7 mb-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white">
                            <h5 class="mb-0"><i class="bi bi-geo-alt"></i> Informasi Pengiriman</h5>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label">Nama Penerima</label>
                                <input type="text" class="form-control bg-light" value="<?= e($user['full_name']) ?>" readonly>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Email</label>
                                <input type="text" class="form-control bg-light" value="<?= e($user['email']) ?>" readonly>
                            </div>

                            <div class="mb-3">
                                <label for="phone" class="form-label">
                                    Nomor Telepon <span class="text-danger">*</span>
                                </label>
                                <input type="tel" class="form-control" id="phone" name="phone"
                                       value="<?= e($_POST['phone'] ?? $user['phone'] ?? '') ?>"
                                       required placeholder="08xxxxxxxxxx">
                            </div>

                            <div class="mb-3">
                                <label for="shipping_address" class="form-label">
                                    Alamat Pengiriman Lengkap <span class="text-danger">*</span>
                                </label>
                                <textarea class="form-control" id="shipping_address" name="shipping_address"
                                          rows="4" required
                                          placeholder="Masukkan alamat lengkap: Jalan, No. Rumah, RT/RW, Kelurahan, Kecamatan, Kota, Kode Pos"><?= e($_POST['shipping_address'] ?? $user['address'] ?? '') ?></textarea>
                                <small class="text-muted">Minimal 20 karakter</small>
                            </div>

                            <div class="mb-0">
                                <label for="notes" class="form-label">Catatan (Opsional)</label>
                                <textarea class="form-control" id="notes" name="notes" rows="2"
                                          placeholder="Catatan tambahan untuk pengiriman"><?= e($_POST['notes'] ?? '') ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Order Summary -->
                <div class="col-lg-5">
                    <div class="card shadow-sm mb-3">
                        <div class="card-header bg-white">
                            <h5 class="mb-0"><i class="bi bi-bag"></i> Ringkasan Pesanan</h5>
                        </div>
                        <div class="card-body p-0">
                            <ul class="list-group list-group-flush">
                                <?php foreach ($cartItems as $item): ?>
                                    <li class="list-group-item">
                                        <div class="d-flex">
                                            <?php if ($item['image'] && file_exists('../assets/uploads/' . $item['image'])): ?>
                                                <img src="../assets/uploads/<?= e($item['image']) ?>"
                                                     alt="" class="cart-img me-3">
                                            <?php else: ?>
                                                <div class="cart-img bg-light d-flex align-items-center justify-content-center me-3">
                                                    <i class="bi bi-image text-muted"></i>
                                                </div>
                                            <?php endif; ?>
                                            <div class="flex-grow-1">
                                                <strong><?= e($item['name']) ?></strong>
                                                <br>
                                                <small class="text-muted">
                                                    Seller: <?= e($item['seller_name']) ?>
                                                </small>
                                                <br>
                                                <small><?= formatRupiah($item['price']) ?> x <?= $item['qty'] ?></small>
                                            </div>
                                            <div class="text-end">
                                                <strong><?= formatRupiah($item['subtotal']) ?></strong>
                                            </div>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-body">
                            <div class="d-flex justify-content-between mb-2">
                                <span>Subtotal</span>
                                <span><?= formatRupiah($total) ?></span>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span>Ongkos Kirim</span>
                                <span class="text-success">Gratis</span>
                            </div>
                            <hr>
                            <div class="d-flex justify-content-between mb-3">
                                <strong>Total Pembayaran</strong>
                                <strong class="text-success fs-4"><?= formatRupiah($total) ?></strong>
                            </div>

                            <div class="alert alert-info small mb-3">
                                <i class="bi bi-info-circle"></i>
                                Dengan menekan tombol "Buat Pesanan", Anda menyetujui syarat dan ketentuan yang berlaku.
                            </div>

                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-success btn-lg">
                                    <i class="bi bi-check-circle"></i> Buat Pesanan
                                </button>
                                <a href="cart.php" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-left"></i> Kembali ke Keranjang
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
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
