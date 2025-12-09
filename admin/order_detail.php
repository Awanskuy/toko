<?php
/**
 * Admin Order Detail & Escrow Management
 */

require_once '../config/database.php';

if (!isset($_SESSION['admin_id'])) {
    redirect('login.php');
}

$pdo = getDBConnection();
$order_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$order_id) {
    setFlashMessage('error', 'Order tidak ditemukan.');
    redirect('dashboard.php');
}

// Get order details
$stmt = $pdo->prepare("
    SELECT o.*, u.full_name as buyer_name, u.email as buyer_email, u.phone as buyer_phone
    FROM orders o
    JOIN users u ON o.buyer_id = u.id
    WHERE o.id = ?
");
$stmt->execute([$order_id]);
$order = $stmt->fetch();

if (!$order) {
    setFlashMessage('error', 'Order tidak ditemukan.');
    redirect('dashboard.php');
}

// Get order items
$stmt = $pdo->prepare("
    SELECT oi.*, p.name as product_name, p.image, u.full_name as seller_name, u.email as seller_email
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    JOIN users u ON p.seller_id = u.id
    WHERE oi.order_id = ?
");
$stmt->execute([$order_id]);
$orderItems = $stmt->fetchAll();

// Get escrow history
$stmt = $pdo->prepare("
    SELECT et.*, a.full_name as admin_name
    FROM escrow_transactions et
    LEFT JOIN admins a ON et.admin_id = a.id
    WHERE et.order_id = ?
    ORDER BY et.created_at DESC
");
$stmt->execute([$order_id]);
$escrowHistory = $stmt->fetchAll();

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', 'Invalid CSRF token.');
        redirect("order_detail.php?id=$order_id");
    }

    $action = $_POST['action'] ?? '';
    $notes = trim($_POST['notes'] ?? '');

    try {
        switch ($action) {
            case 'verify_payment':
                // Verify payment and hold in escrow
                $stmt = $pdo->prepare("
                    UPDATE orders
                    SET status = 'processing',
                        escrow_status = 'holding',
                        admin_notes = ?
                    WHERE id = ?
                ");
                $stmt->execute([$notes, $order_id]);

                // Log escrow transaction
                $stmt = $pdo->prepare("
                    INSERT INTO escrow_transactions (order_id, action, amount, admin_id, notes)
                    VALUES (?, 'hold', ?, ?, ?)
                ");
                $stmt->execute([$order_id, $order['total_amount'], $_SESSION['admin_id'], 'Payment verified. Funds held in escrow.']);

                setFlashMessage('success', 'Pembayaran diverifikasi. Dana ditahan di escrow.');
                break;

            case 'release_funds':
                // Release funds to seller
                $stmt = $pdo->prepare("
                    UPDATE orders
                    SET status = 'completed',
                        escrow_status = 'released',
                        admin_notes = CONCAT(COALESCE(admin_notes, ''), '\n', ?)
                    WHERE id = ?
                ");
                $stmt->execute(["[Release] $notes", $order_id]);

                // Log escrow transaction
                $stmt = $pdo->prepare("
                    INSERT INTO escrow_transactions (order_id, action, amount, admin_id, notes)
                    VALUES (?, 'release', ?, ?, ?)
                ");
                $stmt->execute([$order_id, $order['total_amount'], $_SESSION['admin_id'], $notes ?: 'Funds released to seller.']);

                setFlashMessage('success', 'Dana berhasil direlease ke seller!');
                break;

            case 'refund':
                // Refund to buyer
                $stmt = $pdo->prepare("
                    UPDATE orders
                    SET status = 'refunded',
                        escrow_status = 'refunded',
                        admin_notes = CONCAT(COALESCE(admin_notes, ''), '\n', ?)
                    WHERE id = ?
                ");
                $stmt->execute(["[Refund] $notes", $order_id]);

                // Log escrow transaction
                $stmt = $pdo->prepare("
                    INSERT INTO escrow_transactions (order_id, action, amount, admin_id, notes)
                    VALUES (?, 'refund', ?, ?, ?)
                ");
                $stmt->execute([$order_id, $order['total_amount'], $_SESSION['admin_id'], $notes ?: 'Refunded to buyer.']);

                setFlashMessage('success', 'Dana berhasil di-refund ke buyer.');
                break;

            case 'reject_payment':
                // Reject payment proof
                $stmt = $pdo->prepare("
                    UPDATE orders
                    SET status = 'waiting_payment',
                        payment_proof = NULL,
                        admin_notes = CONCAT(COALESCE(admin_notes, ''), '\n', ?)
                    WHERE id = ?
                ");
                $stmt->execute(["[Rejected] $notes", $order_id]);

                setFlashMessage('warning', 'Bukti pembayaran ditolak. Buyer perlu upload ulang.');
                break;
        }

        redirect("order_detail.php?id=$order_id");

    } catch (Exception $e) {
        setFlashMessage('error', 'Terjadi kesalahan: ' . $e->getMessage());
        redirect("order_detail.php?id=$order_id");
    }
}

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order #<?= e($order['order_number']) ?> - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .timeline-item.success::before { background: #198754; }
        .timeline-item.warning::before { background: #ffc107; }
        .timeline-item.info::before { background: #0dcaf0; }
        .timeline-item.danger::before { background: #dc3545; }
        .payment-proof-img { max-width: 100%; max-height: 400px; border-radius: 10px; cursor: pointer; }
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
                        <h4 class="mb-0">Order #<?= e($order['order_number']) ?></h4>
                        <small class="text-muted">Detail & Manajemen Escrow</small>
                    </div>
                    <a href="transactions.php" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i> Kembali
                    </a>
                </div>

                <?php if ($flash): ?>
                    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : ($flash['type'] === 'warning' ? 'warning' : 'danger') ?> alert-dismissible fade show">
                        <?= e($flash['message']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <!-- Order Info -->
                    <div class="col-lg-8">
                        <!-- Status Cards -->
                        <div class="row mb-4">
                            <div class="col-md-6 mb-3">
                                <div class="card h-100">
                                    <div class="card-body">
                                        <h6 class="text-muted mb-2">Status Order</h6>
                                        <?php
                                        $statusConfig = [
                                            'pending' => ['secondary', 'Menunggu'],
                                            'waiting_payment' => ['warning', 'Menunggu Pembayaran'],
                                            'paid' => ['warning', 'Dibayar - Perlu Verifikasi'],
                                            'processing' => ['info', 'Diproses'],
                                            'shipped' => ['primary', 'Dikirim'],
                                            'delivered' => ['success', 'Sampai - Menunggu Konfirmasi'],
                                            'completed' => ['success', 'Selesai'],
                                            'cancelled' => ['danger', 'Dibatalkan'],
                                            'refunded' => ['danger', 'Refund'],
                                        ];
                                        $sc = $statusConfig[$order['status']] ?? ['secondary', $order['status']];
                                        ?>
                                        <span class="badge bg-<?= $sc[0] ?> fs-6"><?= $sc[1] ?></span>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="card h-100">
                                    <div class="card-body">
                                        <h6 class="text-muted mb-2">Status Escrow</h6>
                                        <?php
                                        $escrowConfig = [
                                            'pending' => ['secondary', 'Pending'],
                                            'holding' => ['info', 'Dana Ditahan'],
                                            'released' => ['success', 'Dana Direlease'],
                                            'refunded' => ['danger', 'Dana Dikembalikan'],
                                        ];
                                        $ec = $escrowConfig[$order['escrow_status']] ?? ['secondary', $order['escrow_status']];
                                        ?>
                                        <span class="badge bg-<?= $ec[0] ?> fs-6"><?= $ec[1] ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Order Items -->
                        <div class="card mb-4">
                            <div class="card-header bg-white">
                                <h6 class="mb-0"><i class="bi bi-box"></i> Item Pesanan</h6>
                            </div>
                            <div class="card-body p-0">
                                <table class="table mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Produk</th>
                                            <th>Seller</th>
                                            <th>Harga</th>
                                            <th>Qty</th>
                                            <th>Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($orderItems as $item): ?>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <?php if ($item['image']): ?>
                                                            <img src="../assets/uploads/<?= e($item['image']) ?>"
                                                                 width="50" height="50" class="rounded me-2"
                                                                 style="object-fit: cover;">
                                                        <?php endif; ?>
                                                        <div><?= e($item['product_name']) ?></div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div><?= e($item['seller_name']) ?></div>
                                                    <small class="text-muted"><?= e($item['seller_email']) ?></small>
                                                </td>
                                                <td><?= formatRupiah($item['price']) ?></td>
                                                <td><?= $item['quantity'] ?></td>
                                                <td><strong><?= formatRupiah($item['subtotal']) ?></strong></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot class="table-light">
                                        <tr>
                                            <td colspan="4" class="text-end"><strong>Total:</strong></td>
                                            <td><strong class="text-success fs-5"><?= formatRupiah($order['total_amount']) ?></strong></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                        <!-- Payment Proof -->
                        <?php if ($order['payment_proof']): ?>
                            <div class="card mb-4">
                                <div class="card-header bg-white">
                                    <h6 class="mb-0"><i class="bi bi-receipt"></i> Bukti Pembayaran</h6>
                                </div>
                                <div class="card-body text-center">
                                    <img src="../assets/uploads/payments/<?= e($order['payment_proof']) ?>"
                                         alt="Payment Proof" class="payment-proof-img"
                                         data-bs-toggle="modal" data-bs-target="#proofModal">
                                    <p class="text-muted mt-2 mb-0">
                                        <small>Klik untuk memperbesar</small>
                                    </p>
                                    <?php if ($order['payment_date']): ?>
                                        <p class="text-muted mb-0">
                                            <small>Diupload: <?= date('d/m/Y H:i', strtotime($order['payment_date'])) ?></small>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Shipping Info -->
                        <?php if ($order['tracking_number']): ?>
                            <div class="card mb-4">
                                <div class="card-header bg-white">
                                    <h6 class="mb-0"><i class="bi bi-truck"></i> Informasi Pengiriman</h6>
                                </div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <strong>No. Resi:</strong>
                                            <p class="mb-0"><?= e($order['tracking_number']) ?></p>
                                        </div>
                                        <div class="col-md-6">
                                            <strong>Tanggal Kirim:</strong>
                                            <p class="mb-0">
                                                <?= $order['shipped_date'] ? date('d/m/Y H:i', strtotime($order['shipped_date'])) : '-' ?>
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Escrow History -->
                        <div class="card">
                            <div class="card-header bg-white">
                                <h6 class="mb-0"><i class="bi bi-clock-history"></i> Riwayat Escrow</h6>
                            </div>
                            <div class="card-body">
                                <?php if (empty($escrowHistory)): ?>
                                    <p class="text-muted text-center mb-0">Belum ada aktivitas escrow</p>
                                <?php else: ?>
                                    <div class="timeline">
                                        <?php foreach ($escrowHistory as $history): ?>
                                            <?php
                                            $actionClass = match($history['action']) {
                                                'hold' => 'info',
                                                'release' => 'success',
                                                'refund' => 'danger',
                                                default => 'warning'
                                            };
                                            $actionLabel = match($history['action']) {
                                                'payment_received' => 'Pembayaran Diterima',
                                                'hold' => 'Dana Ditahan',
                                                'release' => 'Dana Direlease',
                                                'refund' => 'Dana Dikembalikan',
                                                default => $history['action']
                                            };
                                            ?>
                                            <div class="timeline-item <?= $actionClass ?>">
                                                <div class="d-flex justify-content-between">
                                                    <strong><?= $actionLabel ?></strong>
                                                    <small class="text-muted">
                                                        <?= date('d/m/Y H:i', strtotime($history['created_at'])) ?>
                                                    </small>
                                                </div>
                                                <div class="text-success"><?= formatRupiah($history['amount']) ?></div>
                                                <?php if ($history['notes']): ?>
                                                    <small class="text-muted"><?= e($history['notes']) ?></small>
                                                <?php endif; ?>
                                                <?php if ($history['admin_name']): ?>
                                                    <br><small class="text-muted">Oleh: <?= e($history['admin_name']) ?></small>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Sidebar Actions -->
                    <div class="col-lg-4">
                        <!-- Buyer Info -->
                        <div class="card mb-4">
                            <div class="card-header bg-white">
                                <h6 class="mb-0"><i class="bi bi-person"></i> Info Buyer</h6>
                            </div>
                            <div class="card-body">
                                <p class="mb-1"><strong><?= e($order['buyer_name']) ?></strong></p>
                                <p class="mb-1 text-muted"><?= e($order['buyer_email']) ?></p>
                                <p class="mb-3 text-muted"><?= e($order['buyer_phone']) ?></p>
                                <hr>
                                <strong>Alamat Pengiriman:</strong>
                                <p class="mb-0"><?= nl2br(e($order['shipping_address'])) ?></p>
                            </div>
                        </div>

                        <!-- Admin Actions -->
                        <div class="card">
                            <div class="card-header bg-white">
                                <h6 class="mb-0"><i class="bi bi-gear"></i> Aksi Admin</h6>
                            </div>
                            <div class="card-body">
                                <?php if ($order['status'] === 'paid' && $order['escrow_status'] === 'pending'): ?>
                                    <!-- Verify Payment -->
                                    <div class="alert alert-warning">
                                        <i class="bi bi-exclamation-triangle"></i>
                                        <strong>Perlu Verifikasi!</strong><br>
                                        Buyer sudah upload bukti pembayaran.
                                    </div>
                                    <form method="POST" class="mb-3">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="verify_payment">
                                        <div class="mb-3">
                                            <label class="form-label">Catatan (opsional)</label>
                                            <textarea name="notes" class="form-control" rows="2"></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-success w-100 mb-2">
                                            <i class="bi bi-check-circle"></i> Verifikasi & Hold Dana
                                        </button>
                                    </form>
                                    <form method="POST">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="reject_payment">
                                        <div class="mb-3">
                                            <label class="form-label">Alasan Penolakan</label>
                                            <textarea name="notes" class="form-control" rows="2" required></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-outline-danger w-100">
                                            <i class="bi bi-x-circle"></i> Tolak Bukti Pembayaran
                                        </button>
                                    </form>

                                <?php elseif ($order['status'] === 'delivered' && $order['escrow_status'] === 'holding'): ?>
                                    <!-- Release Funds -->
                                    <div class="alert alert-success">
                                        <i class="bi bi-check-circle"></i>
                                        <strong>Siap Release!</strong><br>
                                        Buyer sudah konfirmasi terima barang.
                                    </div>
                                    <form method="POST" class="mb-3">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="release_funds">
                                        <div class="mb-3">
                                            <label class="form-label">Catatan (opsional)</label>
                                            <textarea name="notes" class="form-control" rows="2"></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-success w-100">
                                            <i class="bi bi-cash-coin"></i> Release Dana ke Seller
                                        </button>
                                    </form>

                                <?php elseif ($order['escrow_status'] === 'holding'): ?>
                                    <!-- Waiting for delivery -->
                                    <div class="alert alert-info">
                                        <i class="bi bi-safe"></i>
                                        <strong>Dana Ditahan</strong><br>
                                        Menunggu barang sampai dan dikonfirmasi buyer.
                                    </div>
                                    <p class="text-muted small">
                                        Dana: <strong><?= formatRupiah($order['total_amount']) ?></strong>
                                    </p>
                                    <hr>
                                    <form method="POST" onsubmit="return confirm('Yakin ingin refund? Tindakan ini tidak bisa dibatalkan.')">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="refund">
                                        <div class="mb-3">
                                            <label class="form-label">Alasan Refund</label>
                                            <textarea name="notes" class="form-control" rows="2" required></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-outline-danger w-100">
                                            <i class="bi bi-arrow-counterclockwise"></i> Refund ke Buyer
                                        </button>
                                    </form>

                                <?php elseif ($order['escrow_status'] === 'released'): ?>
                                    <div class="alert alert-success mb-0">
                                        <i class="bi bi-check-circle"></i>
                                        <strong>Transaksi Selesai</strong><br>
                                        Dana sudah direlease ke seller.
                                    </div>

                                <?php elseif ($order['escrow_status'] === 'refunded'): ?>
                                    <div class="alert alert-danger mb-0">
                                        <i class="bi bi-arrow-counterclockwise"></i>
                                        <strong>Dana Dikembalikan</strong><br>
                                        Transaksi ini sudah di-refund.
                                    </div>

                                <?php else: ?>
                                    <p class="text-muted mb-0">Menunggu pembayaran dari buyer...</p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Admin Notes -->
                        <?php if ($order['admin_notes']): ?>
                            <div class="card mt-4">
                                <div class="card-header bg-white">
                                    <h6 class="mb-0"><i class="bi bi-journal-text"></i> Catatan Admin</h6>
                                </div>
                                <div class="card-body">
                                    <pre class="mb-0" style="white-space: pre-wrap; font-family: inherit;"><?= e($order['admin_notes']) ?></pre>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment Proof Modal -->
    <div class="modal fade" id="proofModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Bukti Pembayaran</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <?php if ($order['payment_proof']): ?>
                        <img src="../assets/uploads/payments/<?= e($order['payment_proof']) ?>"
                             alt="Payment Proof" class="img-fluid">
                    <?php endif; ?>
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
