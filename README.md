# 💳 ePay Wallet

**ePay Wallet** adalah aplikasi dompet digital (e-wallet) berbasis web yang dibangun dengan **PHP** dan **MySQL**. Pengguna dapat menyimpan saldo, mentransfer dana, membeli pulsa dan token listrik, serta membayar di merchant lewat kode QR. Setiap transaksi dilindungi PIN dan kode OTP.

![PHP](https://img.shields.io/badge/PHP-8.0-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MariaDB-10.4-003545?logo=mariadb&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?logo=bootstrap&logoColor=white)
![XAMPP](https://img.shields.io/badge/XAMPP-localhost-FB7A24?logo=xampp&logoColor=white)

---

## ✨ Fitur

### 👤 Pengguna
- **Daftar & masuk** dengan PIN, plus fitur **Lupa PIN**
- **Top up saldo**
- **Transfer dana** antar pengguna
- **Beli pulsa** dan **token listrik**
- **Top up game**, belanja online, dan belanja di ePay Supermarket
- **Bayar merchant** dengan memindai kode QR
- **Verifikasi OTP** di setiap transaksi
- **Riwayat transaksi** di dashboard

### 🏪 Merchant
- Portal kasir dengan login terpisah
- Dashboard merchant dengan **kode QR pembayaran**
- Portal merchant Indomaret dengan QRIS
- **Top up** dan **tarik dana** merchant

### 🛠️ Admin
- Panel admin
- Daftar member wallet
- Rekap dana masuk

### 🔒 Keamanan
- Password dan PIN disimpan dalam bentuk hash (`password_hash`)
- Query database memakai *prepared statement* (PDO)
- Token anti-CSRF dan pencegahan transaksi ganda (*double submit*)
- OTP sekali pakai, berlaku 5 menit

---

## 🧰 Teknologi

| Bagian | Teknologi |
|---|---|
| Backend | PHP 8 (PDO) |
| Database | MySQL / MariaDB 10.4 |
| Tampilan | Bootstrap 5.3, Bootstrap Icons, Chart.js |
| QR Code | html5-qrcode (scan), QR Server API (generate) |
| Server lokal | XAMPP (Apache + MySQL) |

---

## 🚀 Cara Menjalankan

1. Install [XAMPP](https://www.apachefriends.org/), lalu jalankan **Apache** dan **MySQL** di XAMPP Control Panel.
2. Clone atau download repo ini ke folder `C:\xampp\htdocs\wallet`:
   ```bash
   git clone https://github.com/BuxerC/Epay-Wallet.git C:\xampp\htdocs\wallet
   ```
3. Buka `http://localhost/phpmyadmin`, buat database baru bernama **`epay_db`**.
4. Pilih database `epay_db`, buka tab **Import**, lalu import file **`epay_db.sql`**.
5. Buka `http://localhost/wallet/login.php` di browser.

> **Catatan:** `epay_db.sql` hanya berisi struktur tabel, tanpa data. Daftarkan akun baru lewat halaman **Daftar**. Akun merchant ditambahkan langsung ke tabel `akun_merchant` melalui phpMyAdmin.

Koneksi database memakai pengaturan bawaan XAMPP (user `root`, tanpa password). Kalau pengaturan MySQL-mu berbeda, ubah username dan password di bagian atas file PHP.

---

## 🗂️ Struktur Database

| Tabel | Isi |
|---|---|
| `users` | Data pengguna, password dan PIN (hash) |
| `wallets` | Saldo setiap pengguna |
| `transactions` | Riwayat semua transaksi |
| `otp_verifications` | Kode OTP dan waktu kedaluwarsa |
| `akun_merchant` | Akun dan saldo merchant |

---

## 📁 Halaman Utama

| File | Fungsi |
|---|---|
| `login.php` / `register.php` | Masuk dan daftar pengguna |
| `transfer.php` | Dashboard pengguna: transfer, pulsa, token, game, bayar merchant |
| `topup.php` | Top up saldo |
| `forgot_pin.php` | Reset PIN |
| `merchant_login.php` / `merchant_dashboard.php` | Portal kasir merchant |
| `merchant_indomaret.php` | Portal merchant Indomaret (QRIS) |
| `topup_merchant.php` / `tarik_dana_merchant.php` | Top up dan tarik dana merchant |
| `admin.php` / `list_member.php` / `dana_masuk.php` | Panel admin |

---

## 👨‍💻 Pembuat

Dibuat oleh **Hengky Fernando**, mahasiswa Teknik Informatika, Institut Bisnis dan Teknologi Pelita Indonesia.

> Proyek ini dibuat untuk keperluan belajar dan bukan layanan keuangan sungguhan.
