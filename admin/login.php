<?php
/**
 * Admin Login Page
 */

require_once '../config/database.php';

// Redirect jika sudah login sebagai admin
if (isset($_SESSION['admin_id'])) {
    redirect('dashboard.php');
}

$errors = [];
$old_username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid CSRF token.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $old_username = $username;

        if (empty($username) || empty($password)) {
            $errors[] = 'Username dan password wajib diisi.';
        } else {
            $pdo = getDBConnection();
            // Login dengan username
            $stmt = $pdo->prepare("SELECT * FROM admins WHERE username = ?");
            $stmt->execute([$username]);
            $admin = $stmt->fetch();

            if ($admin && password_verify($password, $admin['password'])) {
                $_SESSION['admin_id'] = $admin['id'];
                $_SESSION['admin_name'] = $admin['full_name'];
                $_SESSION['admin_username'] = $admin['username'];
                redirect('dashboard.php');
            } else {
                $errors[] = 'Username atau password salah.';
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
    <title>Admin Login - Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        body {
            background: var(--dark-gradient);
        }
        .btn-admin {
            background: linear-gradient(135deg, #e94560 0%, #0f3460 100%);
            border: none;
        }
        .btn-admin:hover {
            background: linear-gradient(135deg, #d63d56 0%, #0d2d52 100%);
        }
    </style>
</head>
<body class="auth-page">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5 col-lg-4">
                <div class="text-center mb-4">
                    <h1 class="text-white"><i class="bi bi-shield-lock"></i> Admin Panel</h1>
                    <p class="text-white-50">Marketplace Escrow System</p>
                </div>

                <div class="card auth-card">
                    <div class="card-body p-4">
                        <h4 class="card-title text-center mb-4">Admin Login</h4>

                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    <?php foreach ($errors as $error): ?>
                                        <li><?= e($error) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="">
                            <?= csrfField() ?>

                            <div class="mb-3">
                                <label for="username" class="form-label">Username</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-person"></i></span>
                                    <input type="text" class="form-control" id="username" name="username"
                                           value="<?= e($old_username) ?>" required placeholder="Masukkan username">
                                </div>
                            </div>

                            <div class="mb-4">
                                <label for="password" class="form-label">Password</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                    <input type="password" class="form-control" id="password" name="password" required placeholder="Masukkan password">
                                </div>
                            </div>

                            <button type="submit" class="btn btn-admin btn-primary w-100 py-2">
                                <i class="bi bi-box-arrow-in-right"></i> Login
                            </button>
                        </form>

                    </div>
                </div>

                <p class="text-center mt-3">
                    <a href="../buyer/index.php" class="text-white-50">
                        <i class="bi bi-arrow-left"></i> Kembali ke Marketplace
                    </a>
                </p>
            </div>
        </div>
    </div>
</body>
</html>
