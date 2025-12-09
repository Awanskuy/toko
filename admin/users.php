<?php
/**
 * Admin Users Management
 */

require_once '../config/database.php';

if (!isset($_SESSION['admin_id'])) {
    redirect('login.php');
}

$pdo = getDBConnection();

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $action = $_POST['action'] ?? '';
        $user_id = (int)($_POST['user_id'] ?? 0);

        switch ($action) {
            case 'create':
                $username = trim($_POST['username'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $password = $_POST['password'] ?? '';
                $full_name = trim($_POST['full_name'] ?? '');
                $role = $_POST['role'] ?? 'buyer';
                $phone = trim($_POST['phone'] ?? '');

                // Validation
                $errors = [];
                if (empty($username) || strlen($username) < 3) {
                    $errors[] = 'Username minimal 3 karakter.';
                }
                if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Email tidak valid.';
                }
                if (empty($password) || strlen($password) < 6) {
                    $errors[] = 'Password minimal 6 karakter.';
                }
                if (empty($full_name)) {
                    $errors[] = 'Nama lengkap wajib diisi.';
                }
                if (!in_array($role, ['seller', 'buyer'])) {
                    $errors[] = 'Role tidak valid.';
                }

                // Check duplicate username/email
                if (empty($errors)) {
                    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
                    $stmt->execute([$username, $email]);
                    if ($stmt->fetch()) {
                        $errors[] = 'Username atau email sudah digunakan.';
                    }
                }

                if (empty($errors)) {
                    try {
                        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare("INSERT INTO users (username, email, password, full_name, role, phone, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
                        $stmt->execute([$username, $email, $hashedPassword, $full_name, $role, $phone]);
                        setFlashMessage('success', 'User berhasil ditambahkan.');
                    } catch (PDOException $e) {
                        setFlashMessage('error', 'Gagal menambahkan user.');
                    }
                } else {
                    setFlashMessage('error', implode(' ', $errors));
                }
                break;

            case 'activate':
                if ($user_id > 0) {
                    $stmt = $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?");
                    $stmt->execute([$user_id]);
                    setFlashMessage('success', 'User berhasil diaktifkan.');
                }
                break;

            case 'deactivate':
                if ($user_id > 0) {
                    $stmt = $pdo->prepare("UPDATE users SET status = 'inactive' WHERE id = ?");
                    $stmt->execute([$user_id]);
                    setFlashMessage('success', 'User berhasil dinonaktifkan.');
                }
                break;

            case 'delete':
                if ($user_id > 0) {
                    // Check if user has orders
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE buyer_id = ?");
                    $stmt->execute([$user_id]);
                    if ($stmt->fetchColumn() > 0) {
                        setFlashMessage('error', 'User tidak bisa dihapus karena memiliki pesanan.');
                    } else {
                        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                        $stmt->execute([$user_id]);
                        setFlashMessage('success', 'User berhasil dihapus.');
                    }
                }
                break;
        }
    }
    redirect('users.php');
}

// Filters
$roleFilter = $_GET['role'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$search = trim($_GET['search'] ?? '');

// Pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 15;
$offset = ($page - 1) * $perPage;

// Build query
$whereConditions = [];
$params = [];

if (!empty($roleFilter)) {
    $whereConditions[] = "role = ?";
    $params[] = $roleFilter;
}

if (!empty($statusFilter)) {
    $whereConditions[] = "status = ?";
    $params[] = $statusFilter;
}

if (!empty($search)) {
    $whereConditions[] = "(full_name LIKE ? OR email LIKE ? OR username LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

// Count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM users $whereClause");
$stmt->execute($params);
$totalUsers = $stmt->fetchColumn();
$totalPages = ceil($totalUsers / $perPage);

// Get users
$sql = "SELECT * FROM users $whereClause ORDER BY created_at DESC LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

// Stats
$stats = [];
$stmt = $pdo->query("SELECT role, COUNT(*) as count FROM users GROUP BY role");
while ($row = $stmt->fetch()) {
    $stats[$row['role']] = $row['count'];
}

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Users - Admin</title>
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
                    <small class="text-white-50">Escrow System</small>
                </div>
                <hr class="text-white-50 mx-3">
                <nav class="nav flex-column">
                    <a class="nav-link" href="dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
                    <a class="nav-link" href="categories.php"><i class="bi bi-tags"></i> Kategori</a>
                    <a class="nav-link active" href="users.php"><i class="bi bi-people"></i> Users</a>
                    <a class="nav-link" href="orders.php"><i class="bi bi-bag"></i> Semua Pesanan</a>
                    <a class="nav-link" href="transactions.php"><i class="bi bi-cash-stack"></i> Transaksi Escrow</a>
                    <a class="nav-link" href="reports.php"><i class="bi bi-graph-up"></i> Laporan</a>
                    <hr class="text-white-50 mx-3">
                    <a class="nav-link" href="logout.php"><i class="bi bi-box-arrow-left"></i> Logout</a>
                </nav>
            </div>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h4 class="mb-0">Kelola Users</h4>
                        <small class="text-muted">Total: <?= $totalUsers ?> users</small>
                    </div>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                        <i class="bi bi-plus-lg"></i> Tambah User
                    </button>
                </div>

                <?php if ($flash): ?>
                    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">
                        <?= e($flash['message']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Stats -->
                <div class="row mb-4">
                    <div class="col-md-4 mb-3">
                        <div class="card border-0 shadow-sm">
                            <div class="card-body d-flex align-items-center">
                                <div class="rounded-circle bg-primary bg-opacity-10 p-3 me-3">
                                    <i class="bi bi-shop text-primary fs-4"></i>
                                </div>
                                <div>
                                    <h4 class="mb-0"><?= $stats['seller'] ?? 0 ?></h4>
                                    <small class="text-muted">Sellers</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="card border-0 shadow-sm">
                            <div class="card-body d-flex align-items-center">
                                <div class="rounded-circle bg-success bg-opacity-10 p-3 me-3">
                                    <i class="bi bi-cart text-success fs-4"></i>
                                </div>
                                <div>
                                    <h4 class="mb-0"><?= $stats['buyer'] ?? 0 ?></h4>
                                    <small class="text-muted">Buyers</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="card border-0 shadow-sm">
                            <div class="card-body d-flex align-items-center">
                                <div class="rounded-circle bg-info bg-opacity-10 p-3 me-3">
                                    <i class="bi bi-people text-info fs-4"></i>
                                </div>
                                <div>
                                    <h4 class="mb-0"><?= array_sum($stats) ?></h4>
                                    <small class="text-muted">Total Users</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <input type="text" class="form-control" name="search" value="<?= e($search) ?>" placeholder="Cari nama, email...">
                            </div>
                            <div class="col-md-2">
                                <select class="form-select" name="role">
                                    <option value="">Semua Role</option>
                                    <option value="seller" <?= $roleFilter === 'seller' ? 'selected' : '' ?>>Seller</option>
                                    <option value="buyer" <?= $roleFilter === 'buyer' ? 'selected' : '' ?>>Buyer</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <select class="form-select" name="status">
                                    <option value="">Semua Status</option>
                                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                                    <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-search"></i> Filter</button>
                            </div>
                            <div class="col-md-2">
                                <a href="users.php" class="btn btn-outline-secondary w-100">Reset</a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Users Table -->
                <div class="card">
                    <div class="card-body p-0">
                        <?php if (empty($users)): ?>
                            <div class="text-center py-5 text-muted">
                                <i class="bi bi-people fs-1"></i>
                                <p class="mt-2">Tidak ada user ditemukan</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>User</th>
                                            <th>Email</th>
                                            <th>Role</th>
                                            <th>Status</th>
                                            <th>Terdaftar</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($users as $user): ?>
                                            <?php
                                            $colors = ['seller' => 'primary', 'buyer' => 'success'];
                                            $color = $colors[$user['role']] ?? 'secondary';
                                            $initials = strtoupper(substr($user['full_name'], 0, 2));
                                            ?>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <div class="avatar bg-<?= $color ?> bg-opacity-10 text-<?= $color ?> me-3">
                                                            <?= $initials ?>
                                                        </div>
                                                        <div>
                                                            <strong><?= e($user['full_name']) ?></strong>
                                                            <br><small class="text-muted">@<?= e($user['username']) ?></small>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td><?= e($user['email']) ?></td>
                                                <td>
                                                    <span class="badge bg-<?= $color ?>"><?= ucfirst($user['role']) ?></span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?= $user['status'] === 'active' ? 'success' : 'danger' ?>">
                                                        <?= ucfirst($user['status']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <small><?= date('d M Y', strtotime($user['created_at'])) ?></small>
                                                </td>
                                                <td>
                                                    <div class="dropdown">
                                                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
                                                            Aksi
                                                        </button>
                                                        <ul class="dropdown-menu">
                                                            <li>
                                                                <a class="dropdown-item" href="user_detail.php?id=<?= $user['id'] ?>">
                                                                    <i class="bi bi-eye"></i> Detail
                                                                </a>
                                                            </li>
                                                            <?php if ($user['status'] === 'active'): ?>
                                                                <li>
                                                                    <form method="POST" class="d-inline">
                                                                        <?= csrfField() ?>
                                                                        <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                                        <input type="hidden" name="action" value="deactivate">
                                                                        <button type="submit" class="dropdown-item text-warning">
                                                                            <i class="bi bi-pause-circle"></i> Nonaktifkan
                                                                        </button>
                                                                    </form>
                                                                </li>
                                                            <?php else: ?>
                                                                <li>
                                                                    <form method="POST" class="d-inline">
                                                                        <?= csrfField() ?>
                                                                        <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                                        <input type="hidden" name="action" value="activate">
                                                                        <button type="submit" class="dropdown-item text-success">
                                                                            <i class="bi bi-check-circle"></i> Aktifkan
                                                                        </button>
                                                                    </form>
                                                                </li>
                                                            <?php endif; ?>
                                                            <li><hr class="dropdown-divider"></li>
                                                            <li>
                                                                <form method="POST" class="d-inline" onsubmit="return confirm('Yakin hapus user ini?')">
                                                                    <?= csrfField() ?>
                                                                    <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                                    <input type="hidden" name="action" value="delete">
                                                                    <button type="submit" class="dropdown-item text-danger">
                                                                        <i class="bi bi-trash"></i> Hapus
                                                                    </button>
                                                                </form>
                                                            </li>
                                                        </ul>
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
                                        Menampilkan <?= $offset + 1 ?> - <?= min($offset + $perPage, $totalUsers) ?> dari <?= $totalUsers ?>
                                    </small>
                                    <nav>
                                        <ul class="pagination pagination-sm mb-0">
                                            <?php
                                            $queryParams = $_GET;
                                            unset($queryParams['page']);
                                            $queryString = http_build_query($queryParams);
                                            ?>
                                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                                <a class="page-link" href="?page=<?= $page - 1 ?><?= $queryString ? '&' . $queryString : '' ?>">&laquo;</a>
                                            </li>
                                            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                                    <a class="page-link" href="?page=<?= $i ?><?= $queryString ? '&' . $queryString : '' ?>"><?= $i ?></a>
                                                </li>
                                            <?php endfor; ?>
                                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                                <a class="page-link" href="?page=<?= $page + 1 ?><?= $queryString ? '&' . $queryString : '' ?>">&raquo;</a>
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
    <!-- Add User Modal -->
    <div class="modal fade" id="addUserModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-person-plus text-primary"></i> Tambah User Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="create">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="username" class="form-label">Username <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="username" name="username" required minlength="3" maxlength="50">
                            <small class="text-muted">Minimal 3 karakter</small>
                        </div>
                        <div class="mb-3">
                            <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" id="email" name="email" required>
                        </div>
                        <div class="mb-3">
                            <label for="password" class="form-label">Password <span class="text-danger">*</span></label>
                            <input type="password" class="form-control" id="password" name="password" required minlength="6">
                            <small class="text-muted">Minimal 6 karakter</small>
                        </div>
                        <div class="mb-3">
                            <label for="full_name" class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="full_name" name="full_name" required>
                        </div>
                        <div class="mb-3">
                            <label for="role" class="form-label">Role <span class="text-danger">*</span></label>
                            <select class="form-select" id="role" name="role" required>
                                <option value="buyer">Buyer</option>
                                <option value="seller">Seller</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="phone" class="form-label">No. Telepon</label>
                            <input type="text" class="form-control" id="phone" name="phone">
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('show');
            document.querySelector('.sidebar-overlay').classList.toggle('show');
        }
    </script>
</body>
</html>
