<?php
/**
 * Payment Page
 * Halaman upload bukti pembayaran
 */

require_once '../config/database.php';

if (!isLoggedIn()) {
    setFlashMessage('error', 'Silakan login terlebih dahulu.');
    redirect('../auth/login.php');
}

$pdo = getDBConnection();
$buyer_id = $_SESSION['user_id'];
$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;

// Get order
$stmt = $pdo->prepare("
    SELECT * FROM orders
    WHERE id = ? AND buyer_id = ? AND status IN ('waiting_payment', 'paid')
");
$stmt->execute([$order_id, $buyer_id]);
$order = $stmt->fetch();

if (!$order) {
    setFlashMessage('error', 'Pesanan tidak ditemukan.');
    redirect('my_orders.php');
}

// Get order items
$stmt = $pdo->prepare("
    SELECT oi.*, p.name as product_name, p.image
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = ?
");
$stmt->execute([$order_id]);
$orderItems = $stmt->fetchAll();

$errors = [];

// Process payment upload
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid CSRF token.';
    } else {
        // Check if file uploaded
        if (!isset($_FILES['payment_proof']) || $_FILES['payment_proof']['error'] === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'Bukti pembayaran wajib diupload.';
        } else {
            $file = $_FILES['payment_proof'];

            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'Terjadi error saat upload file.';
            } else {
                // Check file size (max 5MB)
                if ($file['size'] > 5 * 1024 * 1024) {
                    $errors[] = 'Ukuran file maksimal 5MB.';
                }

                // Check file type
                $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'];
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mimeType = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);

                if (!in_array($mimeType, $allowedTypes)) {
                    $errors[] = 'Format file harus JPEG, JPG, atau PNG.';
                }
            }
        }

        if (empty($errors)) {
            try {
                // Create payments directory
                $uploadDir = '../assets/uploads/payments/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }

                // Generate filename
                $ext = strtolower(pathinfo($_FILES['payment_proof']['name'], PATHINFO_EXTENSION));
                $filename = 'payment_' . $order['order_number'] . '_' . time() . '.' . $ext;
                $uploadPath = $uploadDir . $filename;

                // Delete old payment proof if exists
                if ($order['payment_proof'] && file_exists($uploadDir . $order['payment_proof'])) {
                    unlink($uploadDir . $order['payment_proof']);
                }

                // Move uploaded file
                if (!move_uploaded_file($_FILES['payment_proof']['tmp_name'], $uploadPath)) {
                    throw new Exception('Gagal menyimpan file.');
                }

                // Update order
                $stmt = $pdo->prepare("
                    UPDATE orders
                    SET payment_proof = ?,
                        payment_date = NOW(),
                        status = 'paid'
                    WHERE id = ?
                ");
                $stmt->execute([$filename, $order_id]);

                setFlashMessage('success', 'Bukti pembayaran berhasil diupload! Menunggu verifikasi admin.');
                redirect('my_orders.php');

            } catch (Exception $e) {
                error_log("Payment error: " . $e->getMessage());
                $errors[] = 'Terjadi kesalahan saat memproses pembayaran. Silakan coba lagi.';
            }
        }
    }
}

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembayaran - Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .bank-logo {
            width: 80px;
            height: 40px;
            object-fit: contain;
        }
        .preview-img {
            max-width: 300px;
            max-height: 300px;
            border-radius: 10px;
        }
        @media (max-width: 575.98px) {
            .preview-img {
                max-width: 200px;
                max-height: 200px;
            }
            .bank-card .fs-4 {
                font-size: 1rem !important;
            }
        }
    </style>
</head>
<body class="bg-light">
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="bi bi-shop"></i> Marketplace
            </a>
        </div>
    </nav>

    <div class="container py-4">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="text-center mb-4">
                    <h2><i class="bi bi-credit-card"></i> Pembayaran</h2>
                    <p class="text-muted">Order #<?= e($order['order_number']) ?></p>
                </div>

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

                <!-- Escrow Info -->
                <div class="escrow-info p-4 mb-4">
                    <div class="row align-items-center">
                        <div class="col-md-2 text-center mb-3 mb-md-0">
                            <i class="bi bi-shield-check" style="font-size: 3rem;"></i>
                        </div>
                        <div class="col-md-10">
                            <h5 class="mb-2"><i class="bi bi-lock"></i> Transaksi Aman dengan Escrow</h5>
                            <p class="mb-0 opacity-75">
                                Dana Anda akan ditahan oleh sistem sampai barang diterima.
                                Seller baru menerima pembayaran setelah Anda konfirmasi terima barang.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <!-- Payment Info -->
                    <div class="col-md-6 mb-4">
                        <div class="card h-100">
                            <div class="card-header bg-white">
                                <h5 class="mb-0"><i class="bi bi-bank"></i> Transfer ke Rekening</h5>
                            </div>
                            <div class="card-body">
                                <div class="bank-card p-3 mb-3">
                                    <div class="d-flex align-items-center">
                                        <div class="me-3">
                                            <i class="bi bi-bank2 fs-1 text-primary"></i>
                                        </div>
                                        <div>
                                            <strong>Bank BCA</strong>
                                            <div class="fs-4 font-monospace">1234567890</div>
                                            <small class="text-muted">a.n. Marketplace Admin</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="bank-card p-3 mb-3">
                                    <div class="d-flex align-items-center">
                                        <div class="me-3">
                                            <i class="bi bi-bank2 fs-1 text-success"></i>
                                        </div>
                                        <div>
                                            <strong>Bank Mandiri</strong>
                                            <div class="fs-4 font-monospace">0987654321</div>
                                            <small class="text-muted">a.n. Marketplace Admin</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="alert alert-warning mb-0">
                                    <i class="bi bi-exclamation-triangle"></i>
                                    <strong>Total yang harus ditransfer:</strong>
                                    <div class="fs-4 fw-bold"><?= formatRupiah($order['total_amount']) ?></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Upload Proof -->
                    <div class="col-md-6 mb-4">
                        <div class="card h-100">
                            <div class="card-header bg-white">
                                <h5 class="mb-0"><i class="bi bi-upload"></i> Upload Bukti Transfer</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" enctype="multipart/form-data">
                                    <?= csrfField() ?>

                                    <div class="upload-area mb-3" id="uploadArea" onclick="document.getElementById('payment_proof').click()">
                                        <input type="file" id="payment_proof" name="payment_proof"
                                               accept="image/jpeg,image/png,image/jpg" hidden
                                               onchange="previewImage(this)">
                                        <div id="uploadPlaceholder">
                                            <i class="bi bi-cloud-upload fs-1 text-muted"></i>
                                            <p class="mb-0 mt-2">Klik untuk upload bukti transfer</p>
                                            <small class="text-muted">JPG, JPEG, PNG (Max 5MB)</small>
                                        </div>
                                        <div id="uploadPreview" style="display: none;">
                                            <img id="previewImg" src="" class="preview-img">
                                            <p class="mb-0 mt-2 text-success">
                                                <i class="bi bi-check-circle"></i> File siap diupload
                                            </p>
                                        </div>
                                    </div>

                                    <?php if ($order['payment_proof']): ?>
                                        <div class="alert alert-info">
                                            <i class="bi bi-info-circle"></i>
                                            Anda sudah mengupload bukti pembayaran.
                                            <a href="../assets/uploads/payments/<?= e($order['payment_proof']) ?>" target="_blank">
                                                Lihat bukti
                                            </a>
                                        </div>
                                    <?php endif; ?>

                                    <div class="d-grid gap-2">
                                        <button type="submit" class="btn btn-success btn-lg">
                                            <i class="bi bi-check-circle"></i>
                                            <?= $order['payment_proof'] ? 'Upload Ulang Bukti' : 'Upload Bukti Pembayaran' ?>
                                        </button>
                                        <a href="my_orders.php" class="btn btn-outline-secondary">
                                            Upload Nanti
                                        </a>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Order Summary -->
                <div class="card">
                    <div class="card-header bg-white">
                        <h5 class="mb-0"><i class="bi bi-bag"></i> Ringkasan Pesanan</h5>
                    </div>
                    <div class="card-body p-0">
                        <table class="table mb-0">
                            <tbody>
                                <?php foreach ($orderItems as $item): ?>
                                    <tr>
                                        <td style="width: 80px;">
                                            <?php if ($item['image']): ?>
                                                <img src="../assets/uploads/<?= e($item['image']) ?>"
                                                     width="60" height="60" class="rounded"
                                                     style="object-fit: cover;">
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?= e($item['product_name']) ?></strong>
                                            <br>
                                            <small class="text-muted">
                                                <?= formatRupiah($item['price']) ?> x <?= $item['quantity'] ?>
                                            </small>
                                        </td>
                                        <td class="text-end">
                                            <strong><?= formatRupiah($item['subtotal']) ?></strong>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot class="table-light">
                                <tr>
                                    <td colspan="2" class="text-end"><strong>Total:</strong></td>
                                    <td class="text-end">
                                        <strong class="text-success fs-5"><?= formatRupiah($order['total_amount']) ?></strong>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function previewImage(input) {
            const uploadArea = document.getElementById('uploadArea');
            const placeholder = document.getElementById('uploadPlaceholder');
            const preview = document.getElementById('uploadPreview');
            const previewImg = document.getElementById('previewImg');

            if (input.files && input.files[0]) {
                const file = input.files[0];

                // Validate size
                if (file.size > 5 * 1024 * 1024) {
                    alert('Ukuran file maksimal 5MB!');
                    input.value = '';
                    return;
                }

                const reader = new FileReader();
                reader.onload = function(e) {
                    previewImg.src = e.target.result;
                    placeholder.style.display = 'none';
                    preview.style.display = 'block';
                    uploadArea.classList.add('has-file');
                };
                reader.readAsDataURL(file);
            }
        }
    </script>
</body>
</html>
