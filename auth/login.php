<?php
/**
 * Login Page
 * Halaman login untuk semua role
 */

require_once '../config/database.php';

// Redirect jika sudah login
if (isLoggedIn()) {
    $role = $_SESSION['role'];
    if ($role === 'seller') redirect('../seller/dashboard.php');
    redirect('../buyer/index.php');
}

$errors = [];
$old_email = '';

// Get flash message
$flash = getFlashMessage();

// Process login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid CSRF token. Silakan refresh halaman.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $old_email = $email;

        // Validation
        if (empty($email)) {
            $errors[] = 'Email wajib diisi.';
        }

        if (empty($password)) {
            $errors[] = 'Password wajib diisi.';
        }

        // Verify credentials
        if (empty($errors)) {
            try {
                $pdo = getDBConnection();

                $stmt = $pdo->prepare("
                    SELECT id, username, email, password, full_name, role, status
                    FROM users
                    WHERE email = ?
                ");
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    // Check if user is active
                    if ($user['status'] !== 'active') {
                        $errors[] = 'Akun Anda tidak aktif. Hubungi admin.';
                    } else {
                        // Set session
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['email'] = $user['email'];
                        $_SESSION['role'] = $user['role'];

                        // Redirect based on role
                        if ($user['role'] === 'seller') {
                            redirect('../seller/dashboard.php');
                        } else {
                            redirect('../buyer/index.php');
                        }
                    }
                } else {
                    $errors[] = 'Email atau password salah.';
                }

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
    <title>Login - Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .password-toggle {
            cursor: pointer;
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
        }
    </style>
</head>
<body class="auth-page">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5 col-lg-4">
                <div class="text-center mb-4">
                    <h1 class="text-white"><i class="bi bi-shop"></i> Marketplace</h1>
                    <p class="text-white-50">Platform jual beli terpercaya</p>
                </div>

                <div class="card auth-card">
                    <div class="card-body p-4">
                        <h4 class="card-title text-center mb-4">Login</h4>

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

                        <form method="POST" action="" novalidate>
                            <?= csrfField() ?>

                            <div class="mb-3">
                                <label for="email" class="form-label">Email</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                                    <input type="email" class="form-control" id="email" name="email"
                                           value="<?= e($old_email) ?>" required
                                           placeholder="Masukkan email Anda" autofocus>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label for="password" class="form-label">Password</label>
                                <div class="input-group position-relative">
                                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                    <input type="password" class="form-control" id="password" name="password"
                                           required placeholder="Masukkan password">
                                    <span class="password-toggle" onclick="togglePassword()">
                                        <i class="bi bi-eye" id="toggleIcon"></i>
                                    </span>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-login btn-primary w-100 py-2">
                                <i class="bi bi-box-arrow-in-right"></i> Login
                            </button>
                        </form>

                        <hr class="my-4">

                        <p class="text-center mb-0">
                            Belum punya akun?
                            <a href="register.php" class="text-decoration-none">Daftar sekarang</a>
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
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('toggleIcon');

            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('bi-eye');
                toggleIcon.classList.add('bi-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('bi-eye-slash');
                toggleIcon.classList.add('bi-eye');
            }
        }
    </script>
</body>
</html>
