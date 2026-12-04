<?php
session_start();

// PROTEKSI ADMIN: Hanya mengizinkan user dengan ID 9 (Admin)
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] != 9) {
    die("Akses Ditolak: Halaman ini hanya untuk Administrator.");
}
$my_id = $_SESSION['user_id']; 
$my_name = $_SESSION['nama_lengkap'];

// Konfigurasi Database
$host = 'localhost'; 
$dbname = 'epay_db'; 
$username = 'root'; 
$password = ''; 

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { 
    die("Koneksi Gagal: " . $e->getMessage()); 
}

// Mengambil data seluruh member (ID, Nama, Gender, No HP, DAN SALDO)
$queryMembers = "SELECT u.id, u.nama_lengkap, u.jenis_kelamin, u.no_hp, w.saldo 
                 FROM users u 
                 LEFT JOIN wallets w ON u.id = w.user_id 
                 ORDER BY u.id ASC";
$members = $pdo->query($queryMembers)->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>List Member Wallet - ePay Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    
    <style>
        body { 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            background: #f8fafc; 
            color: #0f172a;
        }
        .navbar-admin {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
        }
        .admin-card { 
            border-radius: 24px; 
            border: none; 
            box-shadow: 0 10px 30px rgba(0,0,0,0.04); 
            background: #ffffff;
        }
        .table-custom { 
            vertical-align: middle; 
        }
        .table-custom th {
            font-weight: 700;
            color: #475569;
            background-color: #f1f5f9;
            border-bottom: 2px solid #e2e8f0;
            padding: 16px;
        }
        .table-custom td {
            padding: 16px;
            color: #334155;
            font-weight: 500;
            border-bottom: 1px solid #f1f5f9;
        }
        .qr-wrapper {
            background: #f8fafc;
            padding: 6px;
            border-radius: 12px;
            display: inline-block;
            border: 1px solid #e2e8f0;
        }
        .badge-gender {
            padding: 6px 12px;
            border-radius: 100px;
            font-size: 12px;
            font-weight: 600;
        }
        .bg-male { background-color: #e0f2fe; color: #0284c7; }
        .bg-female { background-color: #fce7f3; color: #db2777; }
        .bg-unknown { background-color: #f1f5f9; color: #64748b; }
    </style>
</head>
<body>

<nav class="navbar navbar-dark navbar-admin mb-5 py-3">
    <div class="container">
        <span class="navbar-brand fw-bold fs-4">
            <i class="bi bi-shield-lock-fill me-2 text-warning"></i>ePay Admin Panel
        </span>
        <a href="admin.php" class="btn btn-light btn-sm fw-bold rounded-pill px-4">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>
</nav>

<div class="container mb-5">
    <div class="d-flex align-items-center mb-4">
    
    <?php if($_SESSION['user_id'] == 9): ?>
        <a href="dana_masuk.php" class="btn btn-outline-success btn-sm fw-bold">
    <i class="bi bi-box-arrow-in-down me-1"></i> Dana Masuk
</a>
        <a href="admin.php" class="btn btn-warning btn-sm me-2 fw-bold shadow-sm">
            <i class="bi bi-gear-fill me-1"></i>Admin
        </a>
        <a href="list_member.php" class="btn btn-info btn-sm me-2 fw-bold shadow-sm text-white">
            <i class="bi bi-people-fill me-1"></i>Member
        </a>
    <?php endif; ?>
    
    <div class="d-none d-md-block ms-auto text-end">
        <div class="fw-bold" style="font-size: 14px;"><?= htmlspecialchars($my_name) ?></div>
        <div class="text-muted" style="font-size: 12px;">ID Pengguna: #<?= $my_id ?></div>
    </div>
    </div>
    
    <div class="card admin-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover table-custom mb-0">
                <thead>
                    <tr>
                        <th class="text-center" width="10%">ID Member</th>
                        <th width="35%">Data Pengguna</th>
                        <th width="15%">Gender</th>
                        <th width="20%">Saldo Aktif</th>
                        <th class="text-center" width="20%">QR Code (No HP)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($members)): ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1 d-block mb-2"></i> Belum ada data member.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach($members as $m): 
                            // Styling badge gender
                            $jk = strtolower(trim($m['jenis_kelamin']));
                            $badge_class = 'bg-unknown';
                            if ($jk == 'laki-laki' || $jk == 'pria') $badge_class = 'bg-male';
                            elseif ($jk == 'perempuan' || $jk == 'wanita') $badge_class = 'bg-female';
                        ?>
                        <tr>
                            <td class="text-center text-primary fw-bold font-monospace fs-6">
                                #<?= htmlspecialchars($m['id']) ?>
                            </td>
                            <td>
                                <div class="d-flex align-items-center">
                                    <img src="https://ui-avatars.com/api/?name=<?= urlencode($m['nama_lengkap']) ?>&background=random&color=fff&rounded=true" width="36" class="me-3 shadow-sm">
                                    <div>
                                        <span class="fw-bold fs-6 d-block"><?= htmlspecialchars($m['nama_lengkap']) ?></span>
                                        <span class="text-muted small font-monospace"><i class="bi bi-telephone-fill me-1"></i><?= htmlspecialchars($m['no_hp']) ?></span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if($m['jenis_kelamin']): ?>
                                    <span class="badge-gender <?= $badge_class ?>">
                                        <i class="bi <?= $badge_class == 'bg-male' ? 'bi-gender-male' : ($badge_class == 'bg-female' ? 'bi-gender-female' : 'bi-person') ?> me-1"></i>
                                        <?= htmlspecialchars($m['jenis_kelamin']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge-gender bg-unknown">Belum diisi</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <!-- Menampilkan Saldo Real-Time -->
                                <div class="fw-bold text-success" style="font-size: 15px;">
                                    Rp <?= number_format($m['saldo'] ?? 0, 0, ',', '.') ?>
                                </div>
                            </td>
                            <td class="text-center">
                                <div class="qr-wrapper shadow-sm transition">
                                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=80x80&data=<?= urlencode($m['no_hp']) ?>" 
                                         alt="QR Code HP <?= htmlspecialchars($m['no_hp']) ?>" 
                                         class="img-fluid rounded-2" 
                                         style="width: 70px; height: 70px;">
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>