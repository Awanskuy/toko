<?php
/**
 * Production Configuration Example
 *
 * INSTRUKSI:
 * 1. Copy file ini menjadi config.php
 * 2. Ganti semua nilai sesuai dengan informasi hosting Anda
 * 3. JANGAN commit config.php ke git (sudah ada di .gitignore)
 */

// Mode aplikasi: 'development' atau 'production'
define('APP_ENV', 'production');

// Database Configuration - GANTI SESUAI HOSTING
define('DB_HOST', 'localhost');              // Host database dari hosting
define('DB_NAME', 'nama_database_anda');     // Nama database
define('DB_USER', 'username_database');      // Username database dari hosting
define('DB_PASS', 'password_database');      // Password database dari hosting
define('DB_CHARSET', 'utf8mb4');

// Application URL - GANTI DENGAN DOMAIN ANDA
define('APP_URL', 'https://yourdomain.com');

// Error Handling
if (APP_ENV === 'production') {
    // Production: Sembunyikan error dari user
    error_reporting(0);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', __DIR__ . '/../logs/error.log');
} else {
    // Development: Tampilkan semua error
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
}

// Session Configuration
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_secure', APP_ENV === 'production' ? '1' : '0');
ini_set('session.use_strict_mode', '1');

// Timezone
date_default_timezone_set('Asia/Jakarta');
