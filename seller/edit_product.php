<?php
/**
 * Edit Product Page
 * Halaman untuk seller mengedit produk
 */

require_once '../config/database.php';

// Check login & role
if (!isLoggedIn() || !hasRole('seller')) {
    setFlashMessage('error', 'Akses ditolak. Silakan login sebagai seller.');
    redirect('../auth/login.php');
}

$pdo = getDBConnection();
$seller_id = $_SESSION['user_id'];

// Get product ID
$product_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$product_id) {
    setFlashMessage('error', 'ID produk tidak valid.');
    redirect('manage_products.php');
}

// Get product data (verify ownership)
$stmt = $pdo->prepare("
    SELECT * FROM products
    WHERE id = ? AND seller_id = ?
");
$stmt->execute([$product_id, $seller_id]);
$product = $stmt->fetch();

if (!$product) {
    setFlashMessage('error', 'Produk tidak ditemukan atau bukan milik Anda.');
    redirect('manage_products.php');
}

// Get categories for dropdown
$stmt = $pdo->query("SELECT id, name FROM categories ORDER BY name");
$categories = $stmt->fetchAll();

$errors = [];
$old = [
    'name' => $product['name'],
    'category_id' => $product['category_id'],
    'description' => $product['description'],
    'price' => $product['price'],
    'stock' => $product['stock'],
    'status' => $product['status']
];

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid CSRF token. Silakan refresh halaman.';
    } else {
        // Get form data
        $name = trim($_POST['name'] ?? '');
        $category_id = $_POST['category_id'] ?? '';
        $description = trim($_POST['description'] ?? '');
        $price = $_POST['price'] ?? '';
        $stock = $_POST['stock'] ?? '';
        $status = $_POST['status'] ?? 'active';

        // Store old values
        $old = compact('name', 'category_id', 'description', 'price', 'stock', 'status');

        // Validation
        if (empty($name)) {
            $errors[] = 'Nama produk wajib diisi.';
        } elseif (strlen($name) > 255) {
            $errors[] = 'Nama produk maksimal 255 karakter.';
        }

        if (empty($category_id)) {
            $errors[] = 'Kategori wajib dipilih.';
        } else {
            // Verify category exists
            $stmt = $pdo->prepare("SELECT id FROM categories WHERE id = ?");
            $stmt->execute([$category_id]);
            if (!$stmt->fetch()) {
                $errors[] = 'Kategori tidak valid.';
            }
        }

        if (empty($description)) {
            $errors[] = 'Deskripsi produk wajib diisi.';
        }

        if ($price === '' || !is_numeric($price) || $price <= 0) {
            $errors[] = 'Harga harus berupa angka positif.';
        }

        if ($stock === '' || !is_numeric($stock) || $stock < 0 || floor($stock) != $stock) {
            $errors[] = 'Stok harus berupa angka bulat positif.';
        }

        if (!in_array($status, ['active', 'inactive'])) {
            $errors[] = 'Status tidak valid.';
        }

        // Image validation (optional on edit)
        $newImageName = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['image'];

            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'Terjadi error saat upload gambar.';
            } else {
                // Check file size (max 2MB)
                if ($file['size'] > 2 * 1024 * 1024) {
                    $errors[] = 'Ukuran gambar maksimal 2MB.';
                }

                // Check file type
                $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'];
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mimeType = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);

                if (!in_array($mimeType, $allowedTypes)) {
                    $errors[] = 'Format gambar harus JPEG, JPG, atau PNG.';
                }

                // Check extension
                $allowedExt = ['jpg', 'jpeg', 'png'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, $allowedExt)) {
                    $errors[] = 'Ekstensi file harus .jpg, .jpeg, atau .png';
                }
            }
        }

        // Process if no errors
        if (empty($errors)) {
            try {
                $uploadDir = '../assets/uploads/';

                // Handle new image upload
                if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                    // Create uploads directory if not exists
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }

                    // Generate unique filename
                    $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
                    $newImageName = time() . '_' . uniqid() . '.' . $ext;
                    $uploadPath = $uploadDir . $newImageName;

                    // Move uploaded file
                    if (!move_uploaded_file($_FILES['image']['tmp_name'], $uploadPath)) {
                        throw new Exception('Gagal menyimpan gambar.');
                    }

                    // Delete old image
                    if ($product['image'] && file_exists($uploadDir . $product['image'])) {
                        unlink($uploadDir . $product['image']);
                    }
                }

                // Update product
                if ($newImageName) {
                    $stmt = $pdo->prepare("
                        UPDATE products
                        SET category_id = ?, name = ?, description = ?, price = ?, stock = ?, image = ?, status = ?
                        WHERE id = ? AND seller_id = ?
                    ");
                    $stmt->execute([$category_id, $name, $description, $price, $stock, $newImageName, $status, $product_id, $seller_id]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE products
                        SET category_id = ?, name = ?, description = ?, price = ?, stock = ?, status = ?
                        WHERE id = ? AND seller_id = ?
                    ");
                    $stmt->execute([$category_id, $name, $description, $price, $stock, $status, $product_id, $seller_id]);
                }

                setFlashMessage('success', 'Produk berhasil diperbarui!');
                redirect('manage_products.php');

            } catch (Exception $e) {
                // Delete uploaded image if database update fails
                if ($newImageName && file_exists($uploadDir . $newImageName)) {
                    unlink($uploadDir . $newImageName);
                }
                error_log("Edit product error: " . $e->getMessage());
                $errors[] = 'Terjadi kesalahan saat memperbarui produk. Silakan coba lagi.';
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
    <title>Edit Produk - Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .sidebar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .current-image, .preview-image { max-width: 200px; max-height: 200px; border-radius: 10px; }
        .preview-image { display: none; }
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
                        <h4 class="mb-0">Edit Produk</h4>
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb mb-0">
                                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                                <li class="breadcrumb-item"><a href="manage_products.php">Produk</a></li>
                                <li class="breadcrumb-item active">Edit</li>
                            </ol>
                        </nav>
                    </div>
                </div>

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

                <div class="card form-card">
                    <div class="card-body p-4">
                        <form method="POST" action="" enctype="multipart/form-data" novalidate>
                            <?= csrfField() ?>

                            <div class="row">
                                <div class="col-md-8">
                                    <!-- Product Name -->
                                    <div class="mb-3">
                                        <label for="name" class="form-label">
                                            Nama Produk <span class="text-danger">*</span>
                                        </label>
                                        <input type="text" class="form-control" id="name" name="name"
                                               value="<?= e($old['name']) ?>" required maxlength="255"
                                               placeholder="Masukkan nama produk">
                                    </div>

                                    <!-- Category -->
                                    <div class="mb-3">
                                        <label for="category_id" class="form-label">
                                            Kategori <span class="text-danger">*</span>
                                        </label>
                                        <select class="form-select" id="category_id" name="category_id" required>
                                            <option value="">-- Pilih Kategori --</option>
                                            <?php foreach ($categories as $cat): ?>
                                                <option value="<?= $cat['id'] ?>"
                                                    <?= $old['category_id'] == $cat['id'] ? 'selected' : '' ?>>
                                                    <?= e($cat['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <!-- Description -->
                                    <div class="mb-3">
                                        <label for="description" class="form-label">
                                            Deskripsi <span class="text-danger">*</span>
                                        </label>
                                        <textarea class="form-control" id="description" name="description"
                                                  rows="5" required placeholder="Deskripsi lengkap produk"><?= e($old['description']) ?></textarea>
                                    </div>

                                    <div class="row">
                                        <!-- Price -->
                                        <div class="col-md-4 mb-3">
                                            <label for="price" class="form-label">
                                                Harga (Rp) <span class="text-danger">*</span>
                                            </label>
                                            <div class="input-group">
                                                <span class="input-group-text">Rp</span>
                                                <input type="number" class="form-control" id="price" name="price"
                                                       value="<?= e($old['price']) ?>" required min="1"
                                                       placeholder="0">
                                            </div>
                                        </div>

                                        <!-- Stock -->
                                        <div class="col-md-4 mb-3">
                                            <label for="stock" class="form-label">
                                                Stok <span class="text-danger">*</span>
                                            </label>
                                            <input type="number" class="form-control" id="stock" name="stock"
                                                   value="<?= e($old['stock']) ?>" required min="0"
                                                   placeholder="0">
                                        </div>

                                        <!-- Status -->
                                        <div class="col-md-4 mb-3">
                                            <label for="status" class="form-label">
                                                Status <span class="text-danger">*</span>
                                            </label>
                                            <select class="form-select" id="status" name="status" required>
                                                <option value="active" <?= $old['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                                                <option value="inactive" <?= $old['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-md-4">
                                    <!-- Current Image -->
                                    <div class="mb-3">
                                        <label class="form-label">Gambar Saat Ini</label>
                                        <div class="text-center">
                                            <?php if ($product['image'] && file_exists('../assets/uploads/' . $product['image'])): ?>
                                                <img src="../assets/uploads/<?= e($product['image']) ?>"
                                                     alt="<?= e($product['name']) ?>"
                                                     class="current-image img-thumbnail" id="currentImage">
                                            <?php else: ?>
                                                <div class="border rounded p-5 bg-light" id="currentImage">
                                                    <i class="bi bi-image text-muted" style="font-size: 3rem;"></i>
                                                    <p class="text-muted mb-0 mt-2">Tidak ada gambar</p>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <!-- New Image Upload -->
                                    <div class="mb-3">
                                        <label for="image" class="form-label">
                                            Ganti Gambar <small class="text-muted">(Opsional)</small>
                                        </label>
                                        <input type="file" class="form-control" id="image" name="image"
                                               accept="image/jpeg,image/png,image/jpg"
                                               onchange="previewImage(this)">
                                        <small class="text-muted">
                                            Format: JPG, JPEG, PNG. Max: 2MB
                                        </small>
                                    </div>

                                    <!-- New Image Preview -->
                                    <div class="text-center mt-3">
                                        <img id="imagePreview" class="preview-image img-thumbnail" src="" alt="Preview">
                                        <p id="previewLabel" class="text-muted small mt-2" style="display: none;">
                                            Preview gambar baru
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <hr class="my-4">

                            <div class="d-flex justify-content-between">
                                <a href="manage_products.php" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-left"></i> Kembali
                                </a>
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-check-circle"></i> Simpan Perubahan
                                </button>
                            </div>
                        </form>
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

        function previewImage(input) {
            const preview = document.getElementById('imagePreview');
            const previewLabel = document.getElementById('previewLabel');

            if (input.files && input.files[0]) {
                const file = input.files[0];

                // Validate file size (2MB)
                if (file.size > 2 * 1024 * 1024) {
                    alert('Ukuran file terlalu besar! Maksimal 2MB.');
                    input.value = '';
                    return;
                }

                // Validate file type
                const allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'];
                if (!allowedTypes.includes(file.type)) {
                    alert('Format file tidak valid! Gunakan JPG, JPEG, atau PNG.');
                    input.value = '';
                    return;
                }

                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                    previewLabel.style.display = 'block';
                };
                reader.readAsDataURL(file);
            } else {
                preview.style.display = 'none';
                previewLabel.style.display = 'none';
            }
        }

        // Format price input
        document.getElementById('price').addEventListener('input', function(e) {
            this.value = this.value.replace(/[^0-9]/g, '');
        });
    </script>
</body>
</html>
