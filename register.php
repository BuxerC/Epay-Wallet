<?php
session_start();

// Jika user sudah login, arahkan ke dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: transfer.php");
    exit();
}

$host = 'localhost';
$dbname = 'epay_db';
$username = 'root';
$password = ''; 

$pesan_error = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Koneksi Database Gagal: " . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_register'])) {
    // Menangkap inputan dasar
    $nama_lengkap = trim($_POST['nama_lengkap']);
    $email = trim($_POST['email']);
    $no_hp = trim($_POST['no_hp']);
    
    // Menangkap inputan data diri baru
    $tanggal_lahir = trim($_POST['tanggal_lahir']);
    $jenis_kelamin = trim($_POST['jenis_kelamin']);
    $alamat = trim($_POST['alamat']);
    
    // Menangkap PIN
    $pin = trim($_POST['pin']);
    $konfirmasi_pin = trim($_POST['konfirmasi_pin']);

    try {
        // 1. Validasi Input Dasar
        if (strlen($pin) !== 6 || !is_numeric($pin)) {
            throw new Exception("PIN harus berupa 6 digit angka.");
        }
        if ($pin !== $konfirmasi_pin) {
            throw new Exception("Konfirmasi PIN tidak cocok dengan PIN yang dimasukkan.");
        }

        // 2. Cek apakah Email atau No HP sudah pernah didaftarkan
        $stmtCek = $pdo->prepare("SELECT id FROM users WHERE email = ? OR no_hp = ?");
        $stmtCek->execute([$email, $no_hp]);
        if ($stmtCek->fetch()) {
            throw new Exception("Email atau Nomor HP sudah terdaftar. Silakan gunakan yang lain.");
        }

        // 3. Hash PIN untuk keamanan
        $pin_hash = password_hash($pin, PASSWORD_DEFAULT);
        
        // Buat username acak dari email (contoh: budi@email.com -> budi849)
        $username_db = explode('@', $email)[0] . rand(100, 999);
        // Password default
        $password_db = password_hash('default123', PASSWORD_DEFAULT);

        // 4. MULAI TRANSAKSI DATABASE (Buat User & Wallet sekaligus)
        $pdo->beginTransaction();

        // A. Masukkan data ke tabel Users (Ditambah Tanggal Lahir, Jenis Kelamin, dan Alamat)
        $stmtUser = $pdo->prepare("INSERT INTO users (username, email, password, nama_lengkap, no_hp, tanggal_lahir, jenis_kelamin, alamat, pin) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmtUser->execute([$username_db, $email, $password_db, $nama_lengkap, $no_hp, $tanggal_lahir, $jenis_kelamin, $alamat, $pin_hash]);

        // Ambil ID User yang baru saja dibuat
        $new_user_id = $pdo->lastInsertId();

        // B. Buatkan Dompet (Wallet) untuk user tersebut dengan saldo Rp 0
        $stmtWallet = $pdo->prepare("INSERT INTO wallets (user_id, saldo) VALUES (?, 0.00)");
        $stmtWallet->execute([$new_user_id]);

        // Simpan Permanen
        $pdo->commit();

        // Jika sukses, lempar ke halaman login dengan pesan sukses
        header("Location: login.php?status=registered");
        exit();

    } catch (Exception $e) {
        // Batalkan semua jika ada error di tengah jalan
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pesan_error = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar - ePay</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #ffffff; color: #0f172a; }
        .split-layout { min-height: 100vh; }
        
        /* Kolom Kiri */
        .hero-section { background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 100%); position: relative; overflow: hidden; display: flex; flex-direction: column; justify-content: center; color: white; padding: 4rem; }
        .orb-1 { position: absolute; top: -10%; left: -10%; width: 500px; height: 500px; background: rgba(99, 102, 241, 0.3); border-radius: 50%; filter: blur(80px); }
        .orb-2 { position: absolute; bottom: -10%; right: -10%; width: 400px; height: 400px; background: rgba(236, 72, 153, 0.3); border-radius: 50%; filter: blur(80px); }
        .hero-content { position: relative; z-index: 10; }

        /* Kolom Kanan */
        .form-section { display: flex; align-items: center; justify-content: center; background: #ffffff; padding: 2rem 0; }
        .login-wrapper { width: 100%; max-width: 500px; padding: 2rem; } /* Lebar diperbesar sedikit karena ada dua kolom input */
        .brand-logo { font-weight: 800; font-size: 28px; color: #4f46e5; letter-spacing: -1px; margin-bottom: 30px; display: inline-block; }

        /* Input Styling */
        .custom-input-group { position: relative; margin-bottom: 20px; }
        .custom-input-group .form-control { border-radius: 16px; padding: 14px 20px 14px 55px; border: 2px solid #f1f5f9; background: #f8fafc; font-weight: 500; font-size: 14px; color: #334155; transition: all 0.3s ease; }
        .custom-input-group .form-control:focus { background: #ffffff; border-color: #4f46e5; box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1); outline: none; }
        .custom-input-group .input-icon { position: absolute; left: 20px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 18px; z-index: 5; transition: color 0.3s ease; }
        .custom-input-group .form-control:focus + .input-icon { color: #4f46e5; }

        /* Khusus Icon pada Textarea agar berada di atas */
        .custom-input-group textarea.form-control + .input-icon { top: 22px; transform: none; }

        /* Hide panah default bawaan input date & select untuk tampilan lebih bersih */
        .custom-input-group select { appearance: none; -moz-appearance: none; -webkit-appearance: none; }

        .btn-register { background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%); color: white; border: none; border-radius: 16px; padding: 16px; font-weight: 700; font-size: 16px; letter-spacing: 0.5px; width: 100%; transition: all 0.3s ease; box-shadow: 0 10px 25px rgba(79, 70, 229, 0.25); margin-top: 10px; }
        .btn-register:hover { transform: translateY(-3px); box-shadow: 0 15px 35px rgba(79, 70, 229, 0.4); color: white; }
        .alert-custom { background: #fef2f2; border: 1px solid #fecaca; color: #ef4444; border-radius: 12px; padding: 12px 16px; font-size: 14px; font-weight: 500; }
    </style>
</head>
<body>

<div class="container-fluid p-0">
    <div class="row g-0 split-layout">
        
        <div class="col-lg-5 hero-section d-none d-lg-flex">
            <div class="orb-1"></div>
            <div class="orb-2"></div>
            
            <div class="hero-content">
                <div class="mb-5"><i class="bi bi-rocket-takeoff" style="font-size: 3rem; color: #f472b6;"></i></div>
                <h1 class="display-5 fw-bold mb-4 lh-sm">Mulai Perjalanan Finansialmu.</h1>
                <p class="fs-5 text-indigo-200 opacity-75 mb-0" style="max-width: 400px;">
                    Buat akun ePay secara gratis dalam hitungan detik. Nikmati kemudahan bertransaksi tanpa batas.
                </p>
            </div>
        </div>

        <div class="col-lg-7 form-section">
            <div class="login-wrapper">
                
                <div class="text-center d-lg-none mb-4">
                    <div class="brand-logo mb-0"><i class="bi bi-wallet2 me-2"></i>ePay.</div>
                </div>

                <div class="mb-4">
                    <h2 class="fw-bold mb-2">Buat Akun Baru</h2>
                    <p class="text-muted small">Lengkapi identitas diri Anda di bawah ini.</p>
                </div>

                <?php if ($pesan_error): ?>
                    <div class="alert-custom mb-4 d-flex align-items-center">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= $pesan_error ?>
                    </div>
                <?php endif; ?>

                <form action="" method="POST">
                    
                    <div class="custom-input-group">
                        <input type="text" name="nama_lengkap" class="form-control" required placeholder="Nama Lengkap">
                        <i class="bi bi-person input-icon"></i>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="custom-input-group">
                                <input type="date" name="tanggal_lahir" class="form-control text-muted" required>
                                <i class="bi bi-calendar-event input-icon"></i>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="custom-input-group">
                                <select name="jenis_kelamin" class="form-control" required>
                                    <option value="" disabled selected>Pilih Gender...</option>
                                    <option value="Laki-laki">Laki-laki</option>
                                    <option value="Perempuan">Perempuan</option>
                                </select>
                                <i class="bi bi-gender-ambiguous input-icon"></i>
                            </div>
                        </div>
                    </div>

                    <div class="custom-input-group">
                        <textarea name="alamat" class="form-control" rows="2" required placeholder="Alamat Domisili Lengkap"></textarea>
                        <i class="bi bi-geo-alt input-icon"></i>
                    </div>

                    <div class="custom-input-group">
                        <input type="email" name="email" class="form-control" required placeholder="Alamat Email Aktif">
                        <i class="bi bi-envelope input-icon"></i>
                    </div>

                    <div class="custom-input-group">
                        <input type="text" name="no_hp" class="form-control" required placeholder="Nomor Handphone (Contoh: 0812...)">
                        <i class="bi bi-telephone input-icon"></i>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="custom-input-group mb-0">
                                <input type="password" name="pin" class="form-control" required maxlength="6" placeholder="Buat PIN (6 Digit)" style="letter-spacing: 2px;">
                                <i class="bi bi-lock input-icon"></i>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="custom-input-group mb-0">
                                <input type="password" name="konfirmasi_pin" class="form-control" required maxlength="6" placeholder="Ulangi PIN" style="letter-spacing: 2px;">
                                <i class="bi bi-shield-lock input-icon"></i>
                            </div>
                        </div>
                    </div>

                    <button type="submit" name="btn_register" class="btn btn-register mb-4">
                        Daftar ePay Sekarang <i class="bi bi-check-circle ms-2"></i>
                    </button>

                </form>

                <div class="text-center mt-3">
                    <p class="text-muted small fw-medium">
                        Sudah punya akun? <a href="login.php" class="text-decoration-none fw-bold" style="color: #4f46e5;">Masuk di sini</a>
                    </p>
                </div>

            </div>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>