<?php
session_start();

// Jika sudah login, tendang ke dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: transfer.php");
    exit();
}

$host = 'localhost';
$dbname = 'epay_db';
$username = 'root';
$password = ''; 

$pesan_error = '';
$step = 1; // Default: Langkah 1 (Verifikasi Data)

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Koneksi Database Gagal: " . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // ==========================================
    // TAHAP 1: VERIFIKASI EMAIL & NOMOR HP
    // ==========================================
    if (isset($_POST['btn_verify'])) {
        $email = trim($_POST['email']);
        $no_hp = trim($_POST['no_hp']);

        try {
            $stmt = $pdo->prepare("SELECT id, nama_lengkap FROM users WHERE email = ? AND no_hp = ?");
            $stmt->execute([$email, $no_hp]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user) {
                // Data cocok! Simpan ID sementara di session untuk tahap 2
                $_SESSION['reset_user_id'] = $user['id'];
                $_SESSION['reset_nama'] = $user['nama_lengkap'];
                $step = 2; // Lanjut ke form buat PIN baru
            } else {
                throw new Exception("Email atau Nomor HP tidak cocok dengan data kami.");
            }
        } catch (Exception $e) {
            $pesan_error = $e->getMessage();
        }
    }

    // ==========================================
    // TAHAP 2: SIMPAN PIN BARU
    // ==========================================
    elseif (isset($_POST['btn_reset'])) {
        $pin_baru = trim($_POST['pin_baru']);
        $konfirmasi_pin = trim($_POST['konfirmasi_pin']);

        try {
            // Pastikan user tidak bypass (langsung akses tahap 2 tanpa verifikasi)
            if (!isset($_SESSION['reset_user_id'])) {
                throw new Exception("Sesi kadaluarsa. Silakan ulangi dari awal.");
            }

            if (strlen($pin_baru) !== 6 || !is_numeric($pin_baru)) {
                $step = 2; throw new Exception("PIN harus berupa 6 digit angka.");
            }
            if ($pin_baru !== $konfirmasi_pin) {
                $step = 2; throw new Exception("Konfirmasi PIN tidak cocok.");
            }

            // Hash PIN baru
            $pin_hash = password_hash($pin_baru, PASSWORD_DEFAULT);
            $user_id = $_SESSION['reset_user_id'];

            // Update ke database
            $stmtUpdate = $pdo->prepare("UPDATE users SET pin = ? WHERE id = ?");
            $stmtUpdate->execute([$pin_hash, $user_id]);

            // Bersihkan sesi reset agar tidak disalahgunakan
            unset($_SESSION['reset_user_id']);
            unset($_SESSION['reset_nama']);

            // Arahkan ke login dengan notifikasi sukses
            header("Location: login.php?status=pin_reset");
            exit();

        } catch (Exception $e) {
            $pesan_error = $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa PIN - ePay</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #ffffff; color: #0f172a; }
        .split-layout { min-height: 100vh; }
        
        .hero-section { background: linear-gradient(135deg, #0f172a 0%, #064e3b 100%); position: relative; overflow: hidden; display: flex; flex-direction: column; justify-content: center; color: white; padding: 4rem; }
        .orb-1 { position: absolute; top: -10%; left: -10%; width: 500px; height: 500px; background: rgba(16, 185, 129, 0.3); border-radius: 50%; filter: blur(80px); }
        .hero-content { position: relative; z-index: 10; }

        .form-section { display: flex; align-items: center; justify-content: center; background: #ffffff; padding: 2rem 0; }
        .login-wrapper { width: 100%; max-width: 440px; padding: 2rem; }
        
        .custom-input-group { position: relative; margin-bottom: 24px; }
        .custom-input-group .form-control { border-radius: 16px; padding: 16px 20px 16px 55px; border: 2px solid #f1f5f9; background: #f8fafc; font-weight: 500; font-size: 15px; color: #334155; transition: all 0.3s ease; }
        .custom-input-group .form-control:focus { background: #ffffff; border-color: #10b981; box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.1); outline: none; }
        .custom-input-group .input-icon { position: absolute; left: 20px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 20px; z-index: 5; transition: color 0.3s ease; }
        .custom-input-group .form-control:focus + .input-icon { color: #10b981; }

        .btn-primary-custom { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; border: none; border-radius: 16px; padding: 16px; font-weight: 700; font-size: 16px; width: 100%; transition: all 0.3s ease; box-shadow: 0 10px 25px rgba(16, 185, 129, 0.25); }
        .btn-primary-custom:hover { transform: translateY(-3px); box-shadow: 0 15px 35px rgba(16, 185, 129, 0.4); color: white; }
        .alert-custom { background: #fef2f2; border: 1px solid #fecaca; color: #ef4444; border-radius: 12px; padding: 12px 16px; font-size: 14px; font-weight: 500; }
    </style>
</head>
<body>

<div class="container-fluid p-0">
    <div class="row g-0 split-layout">
        
        <div class="col-lg-6 hero-section d-none d-lg-flex">
            <div class="orb-1"></div>
            <div class="hero-content">
                <div class="mb-5"><i class="bi bi-shield-lock" style="font-size: 3rem; color: #6ee7b7;"></i></div>
                <h1 class="display-5 fw-bold mb-4 lh-sm">Keamanan Anda<br>Prioritas Kami.</h1>
                <p class="fs-5 text-emerald-200 opacity-75 mb-0" style="max-width: 400px;">
                    Jangan khawatir jika Anda melupakan PIN. Pulihkan akses akun Anda dengan cepat dan aman.
                </p>
            </div>
        </div>

        <div class="col-lg-6 form-section">
            <div class="login-wrapper">
                
                <?php if ($step == 1): ?>
                    <div class="mb-5">
                        <a href="login.php" class="text-decoration-none text-muted mb-4 d-inline-block"><i class="bi bi-arrow-left me-1"></i> Kembali ke Login</a>
                        <h2 class="fw-bold mb-2">Lupa PIN?</h2>
                        <p class="text-muted">Masukkan Email dan Nomor HP yang terdaftar untuk memverifikasi identitas Anda.</p>
                    </div>

                    <?php if ($pesan_error): ?>
                        <div class="alert-custom mb-4"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= $pesan_error ?></div>
                    <?php endif; ?>

                    <form action="" method="POST">
                        <div class="custom-input-group">
                            <input type="email" name="email" class="form-control" required placeholder="Alamat Email Aktif">
                            <i class="bi bi-envelope input-icon"></i>
                        </div>
                        <div class="custom-input-group">
                            <input type="text" name="no_hp" class="form-control" required placeholder="Nomor Handphone Terdaftar">
                            <i class="bi bi-telephone input-icon"></i>
                        </div>
                        <button type="submit" name="btn_verify" class="btn btn-primary-custom mt-2">
                            Verifikasi Data <i class="bi bi-shield-check ms-2"></i>
                        </button>
                    </form>

                <?php elseif ($step == 2): ?>
                    <div class="mb-5 text-center">
                        <div class="mb-3"><i class="bi bi-unlock text-success" style="font-size: 3rem;"></i></div>
                        <h2 class="fw-bold mb-2">Halo, <?= htmlspecialchars($_SESSION['reset_nama']) ?>!</h2>
                        <p class="text-muted">Identitas terverifikasi. Silakan buat PIN keamanan ePay Anda yang baru.</p>
                    </div>

                    <?php if ($pesan_error): ?>
                        <div class="alert-custom mb-4"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= $pesan_error ?></div>
                    <?php endif; ?>

                    <form action="" method="POST">
                        <div class="custom-input-group">
                            <input type="password" name="pin_baru" class="form-control" required maxlength="6" placeholder="PIN Baru (6 Digit)" style="letter-spacing: 3px;">
                            <i class="bi bi-key input-icon"></i>
                        </div>
                        <div class="custom-input-group">
                            <input type="password" name="konfirmasi_pin" class="form-control" required maxlength="6" placeholder="Ulangi PIN Baru" style="letter-spacing: 3px;">
                            <i class="bi bi-check-all input-icon"></i>
                        </div>
                        <button type="submit" name="btn_reset" class="btn btn-primary-custom mt-2">
                            Simpan PIN Baru <i class="bi bi-floppy ms-2"></i>
                        </button>
                        <a href="forgot_pin.php" class="btn btn-light w-100 mt-3 border-0 py-3" style="border-radius: 16px; font-weight: 600; color: #64748b;">Batalkan</a>
                    </form>
                <?php endif; ?>

            </div>
        </div>

    </div>
</div>
</body>
</html>