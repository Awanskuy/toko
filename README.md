# Marketplace UAS - Multi-Role E-Commerce Platform

Aplikasi marketplace berbasis PHP Native dengan sistem multi-role (Admin, Seller, Buyer). Dibuat untuk memenuhi tugas UAS mata kuliah Pemrograman Web.

## Fitur Utama

### Admin
- Dashboard dengan statistik keseluruhan
- Manajemen pengguna (users)
- Manajemen kategori produk
- Manajemen pesanan
- Laporan transaksi
- Export laporan

### Seller
- Dashboard dengan statistik penjualan
- CRUD produk (Create, Read, Update, Delete)
- Upload gambar produk
- Manajemen pesanan
- Update status order (Pending → Paid → Processing → Shipped → Completed)

### Buyer
- Browse semua produk
- Filter berdasarkan kategori
- Sorting (terbaru, harga, nama)
- Keranjang belanja (session-based)
- Checkout & pemesanan
- Pembayaran
- Riwayat pesanan

## Tech Stack

- **Backend:** PHP 7.4+ (Native)
- **Database:** MySQL 5.7+ / MariaDB
- **Frontend:** Bootstrap 5.3, Bootstrap Icons
- **Security:** PDO Prepared Statements, CSRF Protection, Password Hashing, XSS Prevention

## Struktur Folder

```
project_uas_web/
├── config/
│   └── database.php          # Konfigurasi database & helper functions
├── database/
│   └── marketplace_uas.sql   # SQL schema & seed data
├── auth/
│   ├── login.php             # Halaman login
│   ├── register.php          # Halaman registrasi
│   └── logout.php            # Proses logout
├── admin/
│   ├── login.php             # Login admin
│   ├── logout.php            # Logout admin
│   ├── dashboard.php         # Dashboard admin
│   ├── users.php             # Manajemen pengguna
│   ├── user_detail.php       # Detail pengguna
│   ├── categories.php        # Manajemen kategori
│   ├── orders.php            # Daftar semua pesanan
│   ├── order_detail.php      # Detail pesanan
│   ├── transactions.php      # Daftar transaksi
│   └── reports.php           # Laporan & export
├── seller/
│   ├── dashboard.php         # Dashboard seller
│   ├── add_product.php       # Tambah produk
│   ├── manage_products.php   # Daftar produk
│   ├── edit_product.php      # Edit produk
│   ├── delete_product.php    # Hapus produk (soft delete)
│   ├── orders.php            # Daftar pesanan
│   ├── order_detail.php      # Detail pesanan
│   └── update_order_status.php # Update status pesanan
├── buyer/
│   ├── index.php             # Homepage / browse produk
│   ├── product_detail.php    # Detail produk
│   ├── cart.php              # Keranjang belanja
│   ├── checkout.php          # Proses checkout
│   ├── payment.php           # Halaman pembayaran
│   └── my_orders.php         # Riwayat pesanan
└── assets/
    ├── css/
    │   └── style.css         # Custom stylesheet
    └── uploads/              # Folder upload gambar produk
```

## Instalasi

### 1. Requirements
- XAMPP / WAMP / LAMP dengan PHP 7.4+
- MySQL 5.7+ atau MariaDB 10+
- Web browser modern

### 2. Clone / Download
```bash
# Clone repository
git clone <repository-url> project_uas_web

# Atau download dan extract ke folder htdocs
```

### 3. Setup Database

**Opsi A: Via phpMyAdmin**
1. Buka phpMyAdmin (http://localhost/phpmyadmin)
2. Buat database baru dengan nama `marketplace_uas`
3. Import file `database/marketplace_uas.sql`

**Opsi B: Via Command Line**
```bash
mysql -u root -p < database/marketplace_uas.sql
```

### 4. Konfigurasi Database

Edit file `config/database.php` jika diperlukan:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'marketplace_uas');
define('DB_USER', 'root');
define('DB_PASS', '');
```

### 5. Jalankan Aplikasi

1. Pastikan XAMPP/WAMP sudah running (Apache & MySQL)
2. Akses: `http://localhost/project_uas_web/auth/login.php`

## Demo Accounts

Gunakan akun demo berikut untuk testing:

| Role | Email | Password |
|------|-------|----------|
| Admin | admin@demo.com | password123 |
| Seller | seller@demo.com | password123 |
| Buyer | buyer@demo.com | password123 |

> **Note:** Admin login melalui `/admin/login.php`, sedangkan Seller dan Buyer melalui `/auth/login.php`

## Database Schema

### Tables

**users**
| Column | Type | Description |
|--------|------|-------------|
| id | INT | Primary Key |
| username | VARCHAR(50) | Username unik |
| email | VARCHAR(100) | Email unik |
| password | VARCHAR(255) | Password hash |
| full_name | VARCHAR(100) | Nama lengkap |
| role | ENUM | seller/reseller/buyer |
| phone | VARCHAR(20) | Nomor telepon |
| address | TEXT | Alamat |
| status | ENUM | active/inactive/banned |

**categories**
| Column | Type | Description |
|--------|------|-------------|
| id | INT | Primary Key |
| name | VARCHAR(100) | Nama kategori |
| description | TEXT | Deskripsi |

**products**
| Column | Type | Description |
|--------|------|-------------|
| id | INT | Primary Key |
| seller_id | INT | FK → users |
| category_id | INT | FK → categories |
| name | VARCHAR(255) | Nama produk |
| description | TEXT | Deskripsi |
| price | DECIMAL | Harga |
| stock | INT | Stok |
| image | VARCHAR(255) | Nama file gambar |
| status | ENUM | active/inactive |

**reseller_products**
| Column | Type | Description |
|--------|------|-------------|
| id | INT | Primary Key |
| reseller_id | INT | FK → users |
| product_id | INT | FK → products |
| markup_price | DECIMAL | Harga jual reseller |
| status | ENUM | active/inactive |

**orders**
| Column | Type | Description |
|--------|------|-------------|
| id | INT | Primary Key |
| buyer_id | INT | FK → users |
| order_number | VARCHAR(50) | Nomor order unik |
| total_amount | DECIMAL | Total harga |
| status | ENUM | pending/paid/processing/shipped/completed/cancelled |
| shipping_address | TEXT | Alamat pengiriman |

**order_items**
| Column | Type | Description |
|--------|------|-------------|
| id | INT | Primary Key |
| order_id | INT | FK → orders |
| product_id | INT | FK → products |
| reseller_id | INT | FK → users (nullable) |
| quantity | INT | Jumlah |
| price | DECIMAL | Harga saat beli |
| subtotal | DECIMAL | Subtotal |

## Flow Aplikasi

### Admin Flow
```
Login Admin → Dashboard → Kelola Users/Kategori/Orders → Lihat Transaksi → Export Laporan
```

### Seller Flow
```
Login → Dashboard → Tambah Produk → Kelola Produk → Terima Pesanan → Update Status
```

### Buyer Flow
```
Browse Produk → Detail Produk → Tambah ke Cart → Checkout → Pembayaran → Lihat Pesanan
```

## Security Features

1. **CSRF Protection** - Token pada setiap form
2. **Password Hashing** - Menggunakan `password_hash()` dengan bcrypt
3. **Prepared Statements** - Mencegah SQL Injection
4. **XSS Prevention** - Escape output dengan `htmlspecialchars()`
5. **Role-Based Access Control** - Validasi role di setiap halaman
6. **File Upload Validation** - Validasi tipe dan ukuran file

## Screenshots

### Login Page
![Login](screenshots/login.png)

### Seller Dashboard
![Seller Dashboard](screenshots/seller-dashboard.png)

### Buyer Homepage
![Buyer Homepage](screenshots/buyer-home.png)

*(Tambahkan screenshots sesuai kebutuhan)*

## Pengembangan Selanjutnya

Lihat file [TODO.md](TODO.md) untuk daftar lengkap fitur yang akan dikembangkan.

## Troubleshooting

### Error: Connection Failed
- Pastikan MySQL/MariaDB sudah running
- Cek kredensial database di `config/database.php`
- Pastikan database `marketplace_uas` sudah dibuat

### Error: Upload Gambar Gagal
- Pastikan folder `assets/uploads/` memiliki permission write
- Cek batas `upload_max_filesize` di php.ini

### Error: Session Not Working
- Pastikan `session_start()` dipanggil sebelum output
- Cek konfigurasi session di php.ini

## Kontributor

- [Nama Anda] - Developer

## Lisensi

Project ini dibuat untuk keperluan akademik (Tugas UAS).

---

**Marketplace UAS** - Simple Multi-Role E-Commerce Platform
