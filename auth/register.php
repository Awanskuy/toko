<?php
/**
 * Register Page
 * Halaman registrasi user baru (Seller, Reseller, Buyer)
 */

require_once '../config/database.php';

// Redirect jika sudah login
if (isLoggedIn()) {
    $role = $_SESSION['role'];
    if ($role === 'seller') redirect('../seller/dashboard.php');
    redirect('../buyer/index.php');
}

$errors = [];
$success = '';
$old = [
    'username' => '',
    'email' => '',
    'full_name' => '',
    'role' => '',
    'phone' => ''
];

// Process registration
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid CSRF token. Silakan refresh halaman.';
    } else {
        // Get form data
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $full_name = trim($_POST['full_name'] ?? '');
        $role = $_POST['role'] ?? '';
        $phone = trim($_POST['phone'] ?? '');

        // Store old values for form repopulation
        $old = compact('username', 'email', 'full_name', 'role', 'phone');

        // Validation
        if (empty($username)) {
            $errors[] = 'Username wajib diisi.';
        } elseif (strlen($username) < 3 || strlen($username) > 50) {
            $errors[] = 'Username harus 3-50 karakter.';
        } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
            $errors[] = 'Username hanya boleh huruf, angka, dan underscore.';
        }

        if (empty($email)) {
            $errors[] = 'Email wajib diisi.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email tidak valid.';
        }

        if (empty($password)) {
            $errors[] = 'Password wajib diisi.';
        } elseif (strlen($password) < 6) {
            $errors[] = 'Password minimal 6 karakter.';
        }

        if ($password !== $confirm_password) {
            $errors[] = 'Konfirmasi password tidak cocok.';
        }

        if (empty($full_name)) {
            $errors[] = 'Nama lengkap wajib diisi.';
        }

        if (empty($role) || !in_array($role, ['seller', 'buyer'])) {
            $errors[] = 'Pilih role yang valid.';
        }

        // Check unique username & email
        if (empty($errors)) {
            $pdo = getDBConnection();

            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
            $stmt->execute([$username]);
            if ($stmt->rowCount() > 0) {
                $errors[] = 'Username sudah digunakan.';
            }

            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->rowCount() > 0) {
                $errors[] = 'Email sudah terdaftar.';
            }
        }

        // Insert user if no errors
        if (empty($errors)) {
            try {
                $pdo = getDBConnection();
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare("
                    INSERT INTO users (username, email, password, full_name, role, phone, status)
                    VALUES (?, ?, ?, ?, ?, ?, 'active')
                ");
                $stmt->execute([$username, $email, $hashedPassword, $full_name, $role, $phone]);

                setFlashMessage('success', 'Registrasi berhasil! Silakan login.');
                redirect('login.php');

            } catch (PDOException $e) {
                $errors[] = 'Terjadi kesalahan. Silakan coba lagi.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .role-option {
            cursor: pointer;
            transition: all 0.3s;
        }
        .role-option:hover {
            background-color: #f8f9fa;
        }
        .role-option.selected {
            border-color: #667eea !important;
            background-color: #f0f3ff;
        }
    </style>
</head>
<body class="auth-page py-4">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-5">
                <div class="text-center mb-4">
                    <h1 class="text-white"><i class="bi bi-shop"></i> Marketplace</h1>
                    <p class="text-white-50">Daftar akun baru</p>
                </div>

                <div class="card auth-card">
                    <div class="card-body p-4">
                        <h4 class="card-title text-center mb-4">Registrasi</h4>

                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    <?php foreach ($errors as $error): ?>
                                        <li><?= e($error) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="" novalidate>
                            <?= csrfField() ?>

                            <div class="mb-3">
                                <label for="username" class="form-label">Username <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-person"></i></span>
                                    <input type="text" class="form-control" id="username" name="username"
                                           value="<?= e($old['username']) ?>" required
                                           pattern="[a-zA-Z0-9_]+" minlength="3" maxlength="50"
                                           placeholder="Masukkan username">
                                </div>
                                <small class="text-muted">Huruf, angka, dan underscore saja</small>
                            </div>

                            <div class="mb-3">
                                <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                                    <input type="email" class="form-control" id="email" name="email"
                                           value="<?= e($old['email']) ?>" required
                                           placeholder="contoh@email.com">
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="password" class="form-label">Password <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                        <input type="password" class="form-control" id="password" name="password"
                                               required minlength="6" placeholder="Min. 6 karakter">
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="confirm_password" class="form-label">Konfirmasi <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
                                        <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                                               required placeholder="Ulangi password">
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="full_name" class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-person-badge"></i></span>
                                    <input type="text" class="form-control" id="full_name" name="full_name"
                                           value="<?= e($old['full_name']) ?>" required
                                           placeholder="Nama lengkap Anda">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="phone" class="form-label">No. Telepon</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-phone"></i></span>
                                    <input type="tel" class="form-control" id="phone" name="phone"
                                           value="<?= e($old['phone']) ?>"
                                           placeholder="08xxxxxxxxxx">
                                </div>
                            </div>

                            <div class="mb-4">
                                <label class="form-label">Daftar Sebagai <span class="text-danger">*</span></label>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <div class="role-option border rounded p-3 text-center <?= $old['role'] === 'seller' ? 'selected' : '' ?>"
                                             onclick="selectRole('seller')">
                                            <i class="bi bi-shop fs-3 text-primary"></i>
                                            <div class="fw-bold">Seller</div>
                                            <small class="text-muted">Jual produk</small>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="role-option border rounded p-3 text-center <?= $old['role'] === 'buyer' ? 'selected' : '' ?>"
                                             onclick="selectRole('buyer')">
                                            <i class="bi bi-cart fs-3 text-success"></i>
                                            <div class="fw-bold">Buyer</div>
                                            <small class="text-muted">Beli produk</small>
                                        </div>
                                    </div>
                                </div>
                                <input type="hidden" name="role" id="role" value="<?= e($old['role']) ?>" required>
                            </div>

                            <button type="submit" class="btn btn-register btn-primary w-100 py-2">
                                <i class="bi bi-person-plus"></i> Daftar Sekarang
                            </button>
                        </form>

                        <hr class="my-4">

                        <p class="text-center mb-0">
                            Sudah punya akun?
                            <a href="login.php" class="text-decoration-none">Login di sini</a>
                        </p>
                    </div>
                </div>

                <p class="text-center text-white-50 mt-3">
                    <small>&copy; <?= date('Y') ?> Marketplace UAS</small>
                </p>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function selectRole(role) {
            // Remove selected class from all
            document.querySelectorAll('.role-option').forEach(el => {
                el.classList.remove('selected');
            });
            // Add to clicked one
            event.currentTarget.classList.add('selected');
            // Set hidden input value
            document.getElementById('role').value = role;
        }

        // Password match validation
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            if (this.value !== password) {
                this.setCustomValidity('Password tidak cocok');
            } else {
                this.setCustomValidity('');
            }
        });
    </script>
</body>
</html>
