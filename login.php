<?php
session_start();

// Jika user sudah login penuh, langsung arahkan ke halaman transfer/dashboard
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

// ==========================================
// LOGIKA BATALKAN OTP / KEMBALI KE LOGIN
// ==========================================
if (isset($_GET['action']) && $_GET['action'] == 'cancel_otp') {
    unset($_SESSION['login_pending_user_id']);
    unset($_SESSION['login_pending_nama']);
    unset($_SESSION['otp']);
    unset($_SESSION['otp_expiry']);
    unset($_SESSION['notif_simulasi']);
    header("Location: login.php"); // Sesuaikan dengan nama file ini
    exit();
}

// ==========================================
// TAHAP 2: LOGIKA VERIFIKASI OTP
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_verify_otp'])) {
    $otp_input = trim($_POST['otp_kode']);

    if (isset($_SESSION['otp']) && isset($_SESSION['login_pending_user_id'])) {
        // Cek apakah OTP sudah kadaluarsa (misal: 5 menit)
        if (time() > $_SESSION['otp_expiry']) {
            $pesan_error = "Kode OTP sudah kedaluwarsa. Silakan login kembali.";
            unset($_SESSION['login_pending_user_id'], $_SESSION['login_pending_nama'], $_SESSION['otp'], $_SESSION['otp_expiry']);
        } 
        // Cek apakah OTP cocok
        elseif ($otp_input == $_SESSION['otp']) {
            // Berhasil! Set session utama
            $_SESSION['user_id'] = $_SESSION['login_pending_user_id'];
            $_SESSION['nama_lengkap'] = $_SESSION['login_pending_nama'];

            // Bersihkan session OTP
            unset($_SESSION['login_pending_user_id'], $_SESSION['login_pending_nama'], $_SESSION['otp'], $_SESSION['otp_expiry']);

            header("Location: transfer.php");
            exit();
        } else {
            $pesan_error = "Kode OTP salah. Silakan coba lagi.";
        }
    } else {
        $pesan_error = "Sesi OTP tidak valid. Silakan ulangi login.";
    }
}

// ==========================================
// TAHAP 1: LOGIKA LOGIN VIA NOMOR HP & PIN
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_login'])) {
    $no_hp_input = trim($_POST['no_hp']);
    $pin_input = trim($_POST['pin']);

    try {
        $stmt = $pdo->prepare("SELECT id, nama_lengkap, pin FROM users WHERE no_hp = ?");
        $stmt->execute([$no_hp_input]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            $is_valid = false;

            // Verifikasi PIN
            if (password_verify($pin_input, $user['pin'])) {
                $is_valid = true;
            } 
            // Fallback plaintext update
            elseif ($pin_input === $user['pin']) {
                $pin_hash_baru = password_hash($pin_input, PASSWORD_DEFAULT);
                $stmtUpdate = $pdo->prepare("UPDATE users SET pin = ? WHERE id = ?");
                $stmtUpdate->execute([$pin_hash_baru, $user['id']]);
                $is_valid = true;
            }

            if ($is_valid) {
                // GENERATE OTP (6 Digit Random)
                $otp_code = rand(100000, 999999);
                
                // Simpan ke Sesi Sementara
                $_SESSION['otp'] = $otp_code;
                $_SESSION['otp_expiry'] = time() + 300; 
                $_SESSION['login_pending_user_id'] = $user['id'];
                $_SESSION['login_pending_nama'] = $user['nama_lengkap'];

                // Buat notifikasi simulasi SMS ke dalam session
                $_SESSION['notif_simulasi'] = "Kode OTP ePay Anda adalah: <b>$otp_code</b>. Jangan berikan kode ini kepada siapapun.";
                
                // Refresh halaman untuk memunculkan notifikasi dan form OTP
                header("Location: login.php"); // Sesuaikan nama file
                exit();

            } else {
                throw new Exception("Nomor HP atau PIN salah.");
            }
        } else {
            throw new Exception("Nomor HP tidak terdaftar.");
        }
    } catch (Exception $e) {
        $pesan_error = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - ePay</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #ffffff; color: #0f172a; }
        .split-layout { min-height: 100vh; }
        .hero-section { background: linear-gradient(135deg, #0f172a 0%, #312e81 100%); position: relative; overflow: hidden; display: flex; flex-direction: column; justify-content: center; color: white; padding: 4rem; }
        .orb-1 { position: absolute; top: -10%; left: -10%; width: 500px; height: 500px; background: rgba(99, 102, 241, 0.4); border-radius: 50%; filter: blur(80px); }
        .orb-2 { position: absolute; bottom: -10%; right: -10%; width: 400px; height: 400px; background: rgba(168, 85, 247, 0.4); border-radius: 50%; filter: blur(80px); }
        .hero-content { position: relative; z-index: 10; }
        .form-section { display: flex; align-items: center; justify-content: center; background: #ffffff; }
        .login-wrapper { width: 100%; max-width: 440px; padding: 2rem; }
        .custom-input-group { position: relative; margin-bottom: 24px; }
        .custom-input-group .form-control { border-radius: 16px; padding: 16px 20px 16px 55px; border: 2px solid #f1f5f9; background: #f8fafc; font-weight: 500; font-size: 15px; color: #334155; transition: all 0.3s ease; }
        .custom-input-group .form-control:focus { background: #ffffff; border-color: #4f46e5; box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1); outline: none; }
        .custom-input-group .input-icon { position: absolute; left: 20px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 20px; z-index: 5; transition: color 0.3s ease; }
        .custom-input-group .form-control:focus + .input-icon { color: #4f46e5; }
        
        .otp-input { letter-spacing: 12px; font-size: 24px !important; text-align: center; padding-left: 20px !important; font-weight: 700 !important; }
        
        .btn-primary-custom { background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%); color: white; border: none; border-radius: 16px; padding: 16px; font-weight: 700; font-size: 16px; letter-spacing: 0.5px; width: 100%; transition: all 0.3s ease; box-shadow: 0 10px 25px rgba(79, 70, 229, 0.25); }
        .btn-primary-custom:hover { transform: translateY(-3px); box-shadow: 0 15px 35px rgba(79, 70, 229, 0.4); color: white; }
        .alert-custom-error { background: #fef2f2; border: 1px solid #fecaca; color: #ef4444; border-radius: 12px; padding: 12px 16px; font-size: 14px; font-weight: 500; }
        
        /* Modifikasi bentuk notifikasi agar mirip SMS */
        .toast { border-radius: 16px; box-shadow: 0 10px 40px rgba(0,0,0,0.1); border: 1px solid #f1f5f9; }
        .toast-header { border-top-left-radius: 16px; border-top-right-radius: 16px; background-color: #f8fafc; border-bottom: 1px solid #f1f5f9; }
    </style>
</head>
<body>

<!-- WADAH NOTIFIKASI SIMULASI SMS (TOAST) -->
<?php if (isset($_SESSION['notif_simulasi'])): ?>
<div class="toast-container position-fixed top-0 end-0 p-4" style="z-index: 1055;">
    <div id="smsNotification" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="toast-header">
            <i class="bi bi-chat-dots-fill text-primary me-2 fs-5"></i>
            <strong class="me-auto text-dark" style="font-family: 'Plus Jakarta Sans', sans-serif;">Pesan Baru</strong>
            <small class="text-muted">Baru saja</small>
            <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
        <div class="toast-body fs-6 p-3 text-secondary lh-lg">
            <?= $_SESSION['notif_simulasi'] ?>
        </div>
    </div>
</div>
<?php 
    // Hapus notifikasi dari session agar tidak muncul lagi jika di-refresh
    unset($_SESSION['notif_simulasi']); 
endif; 
?>
<!-- AKHIR WADAH NOTIFIKASI -->

<div class="container-fluid p-0">
    <div class="row g-0 split-layout">
        <div class="col-lg-6 hero-section d-none d-lg-flex">
            <div class="orb-1"></div>
            <div class="orb-2"></div>
            <div class="hero-content">
                <div class="mb-5"><i class="bi bi-shield-check" style="font-size: 3rem; color: #a5b4fc;"></i></div>
                <h1 class="display-5 fw-bold mb-4 lh-sm">Kelola Finansial Anda<br>Dalam Satu Genggaman.</h1>
                <p class="fs-5 text-indigo-200 opacity-75 mb-0" style="max-width: 400px;">Transfer lebih cepat, aman, dan tanpa biaya admin.</p>
            </div>
        </div>

        <div class="col-lg-6 form-section">
            <div class="login-wrapper">
                
                <?php if ($pesan_error): ?>
                    <div class="alert-custom-error mb-4 d-flex align-items-center">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= $pesan_error ?>
                    </div>
                <?php endif; ?>

                <?php 
                // Jika user dalam tahap verifikasi OTP
                if (isset($_SESSION['login_pending_user_id'])): 
                ?>
                    <div class="mb-5 text-center">
                        <h2 class="fw-bold mb-2">Verifikasi OTP</h2>
                        <p class="text-muted">Masukkan 6 digit kode yang baru saja kami kirimkan melalui SMS.</p>
                    </div>

                    <form action="" method="POST">
                        <div class="custom-input-group">
                            <input type="text" name="otp_kode" class="form-control otp-input" required maxlength="6" placeholder="------" autocomplete="off" autofocus>
                        </div>

                        <button type="submit" name="btn_verify_otp" class="btn btn-primary-custom mb-3">Verifikasi & Masuk</button>
                        
                        <div class="text-center">
                            <a href="?action=cancel_otp" class="text-decoration-none text-muted small fw-medium">Batalkan dan kembali ke awal</a>
                        </div>
                    </form>

                <?php else: 
                // Jika user masih di halaman login biasa
                ?>
                    <div class="mb-5">
                        <h2 class="fw-bold mb-2">Selamat Datang Kembali</h2>
                        <p class="text-muted">Silakan masuk menggunakan nomor handphone Anda.</p>
                    </div>

                    <form action="" method="POST">
                        <div class="custom-input-group">
                            <input type="text" name="no_hp" class="form-control" required placeholder="Nomor Handphone Terdaftar">
                            <i class="bi bi-telephone input-icon"></i>
                        </div>

                        <div class="custom-input-group">
                            <input type="password" name="pin" class="form-control" required maxlength="6" placeholder="PIN Keamanan (6 Digit)" style="letter-spacing: 3px;">
                            <i class="bi bi-lock input-icon"></i>
                        </div>

                        <button type="submit" name="btn_login" class="btn btn-primary-custom mb-4">Masuk Sekarang <i class="bi bi-arrow-right ms-2"></i></button>
                        
                        <div class="text-center">
                            <p class="text-muted small fw-medium mb-0">Belum punya akun? <a href="register.php" class="text-decoration-none fw-bold" style="color: #4f46e5;">Daftar gratis</a></p>
                        </div>
                    </form>
                <?php endif; ?>

            </div>
        </div>
    </div>
</div>

<!-- Script Bootstrap untuk menjalankan Notifikasi (Toast) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Cek apakah ada elemen notifikasi SMS
        var toastElList = [].slice.call(document.querySelectorAll('.toast'));
        var toastList = toastElList.map(function (toastEl) {
            // Tampilkan notifikasi selama 15 detik (15000 ms) sebelum hilang sendiri
            return new bootstrap.Toast(toastEl, { delay: 15000 }); 
        });
        
        toastList.forEach(toast => toast.show());
    });
</script>
</body>
</html>