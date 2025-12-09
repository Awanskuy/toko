<?php
/**
 * Admin Categories Management
 * CRUD untuk kategori produk
 */

require_once '../config/database.php';

// Check admin login
if (!isset($_SESSION['admin_id'])) {
    redirect('login.php');
}

$pdo = getDBConnection();
$errors = [];
$editCategory = null;

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', 'Invalid CSRF token.');
        redirect('categories.php');
    }

    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'create':
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');

            // Validation
            if (empty($name)) {
                setFlashMessage('error', 'Nama kategori wajib diisi.');
            } elseif (strlen($name) > 100) {
                setFlashMessage('error', 'Nama kategori maksimal 100 karakter.');
            } else {
                // Check duplicate
                $stmt = $pdo->prepare("SELECT id FROM categories WHERE name = ?");
                $stmt->execute([$name]);
                if ($stmt->fetch()) {
                    setFlashMessage('error', 'Kategori dengan nama tersebut sudah ada.');
                } else {
                    try {
                        $stmt = $pdo->prepare("INSERT INTO categories (name, description) VALUES (?, ?)");
                        $stmt->execute([$name, $description]);
                        setFlashMessage('success', 'Kategori berhasil ditambahkan.');
                    } catch (PDOException $e) {
                        setFlashMessage('error', 'Gagal menambahkan kategori.');
                    }
                }
            }
            redirect('categories.php');
            break;

        case 'update':
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');

            if (empty($name)) {
                setFlashMessage('error', 'Nama kategori wajib diisi.');
            } elseif (strlen($name) > 100) {
                setFlashMessage('error', 'Nama kategori maksimal 100 karakter.');
            } else {
                // Check duplicate (exclude current)
                $stmt = $pdo->prepare("SELECT id FROM categories WHERE name = ? AND id != ?");
                $stmt->execute([$name, $id]);
                if ($stmt->fetch()) {
                    setFlashMessage('error', 'Kategori dengan nama tersebut sudah ada.');
                } else {
                    try {
                        $stmt = $pdo->prepare("UPDATE categories SET name = ?, description = ? WHERE id = ?");
                        $stmt->execute([$name, $description, $id]);
                        setFlashMessage('success', 'Kategori berhasil diperbarui.');
                    } catch (PDOException $e) {
                        setFlashMessage('error', 'Gagal memperbarui kategori.');
                    }
                }
            }
            redirect('categories.php');
            break;

        case 'delete':
            $id = (int)($_POST['id'] ?? 0);

            // Check if category has products
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
            $stmt->execute([$id]);
            $productCount = $stmt->fetchColumn();

            if ($productCount > 0) {
                setFlashMessage('error', "Tidak dapat menghapus kategori. Masih ada $productCount produk dalam kategori ini.");
            } else {
                try {
                    $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
                    $stmt->execute([$id]);
                    setFlashMessage('success', 'Kategori berhasil dihapus.');
                } catch (PDOException $e) {
                    setFlashMessage('error', 'Gagal menghapus kategori.');
                }
            }
            redirect('categories.php');
            break;
    }
}

// Handle edit mode
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
    $stmt->execute([$editId]);
    $editCategory = $stmt->fetch();
}

// Get all categories with product count
$stmt = $pdo->query("
    SELECT c.*, COUNT(p.id) as product_count
    FROM categories c
    LEFT JOIN products p ON c.id = p.category_id
    GROUP BY c.id
    ORDER BY c.name ASC
");
$categories = $stmt->fetchAll();

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Kategori - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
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
                    <small class="text-white-50">Marketplace System</small>
                </div>
                <hr class="text-white-50 mx-3">
                <nav class="nav flex-column">
                    <a class="nav-link" href="dashboard.php">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                    <a class="nav-link active" href="categories.php">
                        <i class="bi bi-tags"></i> Kategori
                    </a>
                    <a class="nav-link" href="users.php">
                        <i class="bi bi-people"></i> Users
                    </a>
                    <a class="nav-link" href="orders.php">
                        <i class="bi bi-bag"></i> Semua Pesanan
                    </a>
                    <a class="nav-link" href="transactions.php">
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
                        <h4 class="mb-0">Kelola Kategori</h4>
                        <small class="text-muted">Manajemen kategori produk</small>
                    </div>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">
                        <i class="bi bi-plus-lg"></i> Tambah Kategori
                    </button>
                </div>

                <?php if ($flash): ?>
                    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">
                        <?= e($flash['message']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Categories Table -->
                <div class="card shadow-sm">
                    <div class="card-body p-0">
                        <?php if (empty($categories)): ?>
                            <div class="text-center py-5">
                                <i class="bi bi-tags text-muted" style="font-size: 4rem;"></i>
                                <h5 class="mt-3">Belum ada kategori</h5>
                                <p class="text-muted">Tambahkan kategori pertama Anda</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th style="width: 60px;">ID</th>
                                            <th>Nama Kategori</th>
                                            <th>Deskripsi</th>
                                            <th style="width: 120px;">Jumlah Produk</th>
                                            <th style="width: 150px;">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($categories as $cat): ?>
                                            <tr>
                                                <td><span class="badge bg-secondary"><?= $cat['id'] ?></span></td>
                                                <td>
                                                    <strong><?= e($cat['name']) ?></strong>
                                                </td>
                                                <td>
                                                    <small class="text-muted">
                                                        <?= e($cat['description'] ?: '-') ?>
                                                    </small>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info"><?= $cat['product_count'] ?> produk</span>
                                                </td>
                                                <td>
                                                    <div class="btn-group" role="group">
                                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                                                onclick="editCategory(<?= $cat['id'] ?>, '<?= e(addslashes($cat['name'])) ?>', '<?= e(addslashes($cat['description'] ?? '')) ?>')"
                                                                title="Edit">
                                                            <i class="bi bi-pencil"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-sm btn-outline-danger"
                                                                onclick="confirmDelete(<?= $cat['id'] ?>, '<?= e(addslashes($cat['name'])) ?>', <?= $cat['product_count'] ?>)"
                                                                title="Hapus">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="card-footer bg-white">
                        <small class="text-muted">Total: <?= count($categories) ?> kategori</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Modal -->
    <div class="modal fade" id="addModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-plus-circle text-primary"></i> Tambah Kategori</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="create">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="addName" class="form-label">Nama Kategori <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="addName" name="name" required maxlength="100">
                        </div>
                        <div class="mb-3">
                            <label for="addDescription" class="form-label">Deskripsi</label>
                            <textarea class="form-control" id="addDescription" name="description" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg"></i> Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-pencil text-primary"></i> Edit Kategori</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" id="editId">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="editName" class="form-label">Nama Kategori <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="editName" name="name" required maxlength="100">
                        </div>
                        <div class="mb-3">
                            <label for="editDescription" class="form-label">Deskripsi</label>
                            <textarea class="form-control" id="editDescription" name="description" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg"></i> Update
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-exclamation-triangle text-danger"></i> Konfirmasi Hapus</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" id="deleteId">
                    <div class="modal-body">
                        <p>Anda yakin ingin menghapus kategori <strong id="deleteName"></strong>?</p>
                        <div id="deleteWarning" class="alert alert-warning d-none">
                            <i class="bi bi-exclamation-triangle"></i>
                            <span id="deleteWarningText"></span>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger" id="deleteBtn">
                            <i class="bi bi-trash"></i> Hapus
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

        function editCategory(id, name, description) {
            document.getElementById('editId').value = id;
            document.getElementById('editName').value = name;
            document.getElementById('editDescription').value = description;
            new bootstrap.Modal(document.getElementById('editModal')).show();
        }

        function confirmDelete(id, name, productCount) {
            document.getElementById('deleteId').value = id;
            document.getElementById('deleteName').textContent = name;

            const warning = document.getElementById('deleteWarning');
            const warningText = document.getElementById('deleteWarningText');
            const deleteBtn = document.getElementById('deleteBtn');

            if (productCount > 0) {
                warning.classList.remove('d-none');
                warningText.textContent = `Kategori ini memiliki ${productCount} produk. Tidak dapat dihapus.`;
                deleteBtn.disabled = true;
            } else {
                warning.classList.add('d-none');
                deleteBtn.disabled = false;
            }

            new bootstrap.Modal(document.getElementById('deleteModal')).show();
        }
    </script>
</body>
</html>
