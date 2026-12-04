<?php
session_start();

// Jika sudah login, langsung arahkan ke halaman dashboard merchant
if (isset($_SESSION['user'])) {
    header("Location: merchant_indomaret.php");
    exit;
}

$error = "";

// Proses form saat tombol login ditekan
if (isset($_POST['login'])) {
    $host = 'localhost';
    $dbname = 'epay_db'; 
    $db_user = 'root'; 
    $db_pass = '';     

    try {
        $koneksi = new PDO("mysql:host=$host;dbname=$dbname", $db_user, $db_pass);
        $koneksi->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $user = $_POST['user'];
        $password = $_POST['password'];

        // Cek data di tabel akun_merchant
        $query = "SELECT * FROM akun_merchant WHERE user = :user AND password = :password";
        $stmt = $koneksi->prepare($query);
        $stmt->execute([
            ':user' => $user,
            ':password' => $password
        ]);

        $akun = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($akun) {
            // Jika benar, buat sesi dan arahkan ke dashboard
            $_SESSION['user'] = $akun['user'];
            $_SESSION['nama_merchant'] = $akun['nama_merchant'];
            
            echo "<script>
                    alert('Login Berhasil! Selamat datang " . $akun['nama_merchant'] . "');
                    window.location.href = 'merchant_indomaret.php';
                  </script>";
            exit;
        } else {
            $error = "Username atau Password salah!";
        }

    } catch (PDOException $e) {
        $error = "Koneksi Database Gagal: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk Kasir - Portal Merchant</title>
    
    <!-- Font & Icons -->
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #ffffff; color: #0f172a; }
        .split-layout { min-height: 100vh; }
        
        /* Bagian Kiri (Banner/Branding) */
        .hero-section { 
            background: linear-gradient(135deg, #00529C 0%, #002b5e 100%); 
            position: relative; 
            overflow: hidden; 
            display: flex; 
            flex-direction: column; 
            justify-content: center; 
            color: white; 
            padding: 4rem; 
        }
        .orb-1 { position: absolute; top: -10%; left: -10%; width: 500px; height: 500px; background: rgba(255, 210, 0, 0.15); border-radius: 50%; filter: blur(80px); }
        .orb-2 { position: absolute; bottom: -10%; right: -10%; width: 400px; height: 400px; background: rgba(255, 255, 255, 0.1); border-radius: 50%; filter: blur(80px); }
        .hero-content { position: relative; z-index: 10; }
        
        /* Bagian Kanan (Form) */
        .form-section { display: flex; align-items: center; justify-content: center; background: #ffffff; }
        .login-wrapper { width: 100%; max-width: 440px; padding: 2rem; }
        
        .brand-logo { font-weight: 800; font-size: 28px; color: #00529C; letter-spacing: -1px; margin-bottom: 30px; display: inline-block; }
        .brand-logo span { color: #FFD200; }

        /* Styling Input Field Modern */
        .custom-input-group { position: relative; margin-bottom: 24px; }
        .custom-input-group .form-control { border-radius: 16px; padding: 16px 20px 16px 55px; border: 2px solid #f1f5f9; background: #f8fafc; font-weight: 500; font-size: 15px; color: #334155; transition: all 0.3s ease; }
        .custom-input-group .form-control:focus { background: #ffffff; border-color: #00529C; box-shadow: 0 0 0 4px rgba(0, 82, 156, 0.1); outline: none; }
        
        .custom-input-group .input-icon { position: absolute; left: 20px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 20px; z-index: 5; transition: color 0.3s ease; }
        .custom-input-group .form-control:focus + .input-icon { color: #00529C; }
        
        /* Tombol */
        .btn-primary-custom { background: #FFD200; color: #00529C; border: none; border-radius: 16px; padding: 16px; font-weight: 800; font-size: 16px; letter-spacing: 0.5px; width: 100%; transition: all 0.3s ease; box-shadow: 0 8px 20px rgba(255, 210, 0, 0.3); }
        .btn-primary-custom:hover { transform: translateY(-3px); box-shadow: 0 12px 25px rgba(255, 210, 0, 0.4); color: #002b5e; background: #ffe040; }
        
        .btn-outline-custom { border: 2px solid #f1f5f9; color: #64748b; border-radius: 16px; padding: 14px; font-weight: 700; width: 100%; transition: all 0.3s ease; background: transparent; text-decoration: none; display: inline-block; text-align: center; }
        .btn-outline-custom:hover { background: #f8fafc; color: #0f172a; border-color: #e2e8f0; }

        .alert-custom-error { background: #fef2f2; border: 1px solid #fecaca; color: #ef4444; border-radius: 12px; padding: 12px 16px; font-size: 14px; font-weight: 600; }
    </style>
</head>
<body>

<div class="container-fluid p-0">
    <div class="row g-0 split-layout">
        
        <!-- KOLOM KIRI (Hanya tampil di layar besar) -->
        <div class="col-lg-6 hero-section d-none d-lg-flex">
            <div class="orb-1"></div>
            <div class="orb-2"></div>
            <div class="hero-content">
                <div class="mb-4"><i class="bi bi-shop" style="font-size: 3.5rem; color: #FFD200;"></i></div>
                <h1 class="display-5 fw-bold mb-4 lh-sm">Portal Merchant <br><span style="color: #FFD200;">Pipay.</span></h1>
                <p class="fs-5 text-white opacity-75 mb-0" style="max-width: 450px;">
                    Kelola transaksi masuk, layani top-up pelanggan, dan tarik komisi Anda dengan cepat & aman.
                </p>
            </div>
        </div>

        <!-- KOLOM KANAN (Form Login) -->
        <div class="col-lg-6 form-section">
            <div class="login-wrapper">
                
                <!-- Logo untuk tampilan mobile -->
                <div class="text-center d-lg-none mb-4">
                    <div class="brand-logo mb-0"><i class="bi bi-shop me-2 text-warning"></i>Pipay <span>Merchant</span></div>
                </div>

                <div class="mb-5">
                    <h2 class="fw-bolder mb-2 text-dark">Masuk Kasir</h2>
                    <p class="text-muted small">Silakan masukkan identitas sistem kasir Anda.</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert-custom-error mb-4 d-flex align-items-center shadow-sm">
                        <i class="bi bi-exclamation-triangle-fill me-3 fs-5"></i>
                        <div><?= $error ?></div>
                    </div>
                <?php endif; ?>

                <form action="" method="POST">
                    
                    <div class="custom-input-group">
                        <input type="text" name="user" class="form-control" required placeholder="Username Kasir (Contoh: kasir_indo1)" autocomplete="off">
                        <i class="bi bi-person input-icon"></i>
                    </div>

                    <div class="custom-input-group mb-4">
                        <input type="password" name="password" class="form-control" required placeholder="Password Keamanan">
                        <i class="bi bi-lock input-icon"></i>
                    </div>

                    <button type="submit" name="login" class="btn btn-primary-custom mb-3">
                        Masuk Sistem <i class="bi bi-arrow-right-circle ms-2"></i>
                    </button>
                    
                </form>
                
                <div class="mt-4 text-center">
                    <div class="d-flex align-items-center justify-content-center mb-3">
                        <hr class="flex-grow-1" style="border-color: #e2e8f0;">
                        <span class="mx-3 text-muted small fw-bold">ATAU</span>
                        <hr class="flex-grow-1" style="border-color: #e2e8f0;">
                    </div>
                    
                    <a href="transfer.php" class="btn-outline-custom">
                        <i class="bi bi-wallet2 me-2"></i> Kembali ke ePay Personal
                    </a>
                </div>

            </div>
        </div>
        
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>