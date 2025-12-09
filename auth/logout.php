<?php
/**
 * Logout
 * Menghapus session dan redirect ke login
 */

require_once '../config/database.php';

// Destroy session
$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

session_destroy();

// Start new session for flash message
session_start();
setFlashMessage('success', 'Anda telah berhasil logout.');

// Redirect to login
header("Location: login.php");
exit;
