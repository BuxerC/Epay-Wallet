<?php
session_start();

// PROTEKSI ADMIN
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] != 9) {
    die("Akses Ditolak: Halaman ini hanya untuk Administrator.");
}

$host = 'localhost'; $dbname = 'epay_db'; $username = 'root'; $password = '';
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { die("Koneksi Database Gagal."); }

$pesan = ''; $tipe = '';

// Notifikasi
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'approved') { $pesan = "Dana masuk berhasil disetujui. Saldo telah ditambahkan."; $tipe = "success"; }
    elseif ($_GET['status'] == 'rejected') { $pesan = "Permintaan dana masuk berhasil ditolak."; $tipe = "danger"; }
    elseif ($_GET['status'] == 'error') { $pesan = "Terjadi kesalahan saat memproses data."; $tipe = "danger"; }
}

// ==========================================
// LOGIKA VERIFIKASI DANA MASUK (SETUJUI / TOLAK)
// ==========================================
if (isset($_GET['action']) && isset($_GET['id_trx'])) {
    $id_trx = $_GET['id_trx'];
    $action = $_GET['action'];

    try {
        $pdo->beginTransaction();

        $stmtTrx = $pdo->prepare("SELECT * FROM transactions WHERE id = ? AND status = 'pending' FOR UPDATE");
        $stmtTrx->execute([$id_trx]);
        $trx = $stmtTrx->fetch();

        if ($trx) {
            if ($action == 'approve') {
                // Tambah Saldo
                $stmtWallet = $pdo->prepare("UPDATE wallets SET saldo = saldo + ? WHERE id = ?");
                $stmtWallet->execute([$trx['jumlah'], $trx['penerima_wallet_id']]);

                // Update Status
                $stmtUpdateTrx = $pdo->prepare("UPDATE transactions SET status = 'berhasil', keterangan = CONCAT(keterangan, ' [Disetujui Admin]') WHERE id = ?");
                $stmtUpdateTrx->execute([$id_trx]);

                $pdo->commit();
                header("Location: dana_masuk.php?status=approved");
                exit();
            } elseif ($action == 'reject') {
                // Update Status ke Gagal
                $stmtUpdateTrx = $pdo->prepare("UPDATE transactions SET status = 'gagal', keterangan = CONCAT(keterangan, ' [Ditolak Admin]') WHERE id = ?");
                $stmtUpdateTrx->execute([$id_trx]);

                $pdo->commit();
                header("Location: dana_masuk.php?status=rejected");
                exit();
            }
        } else {
            throw new Exception("Transaksi tidak ditemukan atau sudah diproses.");
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        header("Location: dana_masuk.php?status=error");
        exit();
    }
}

// ==========================================
// AMBIL DATA DANA MASUK (TOP UP)
// ==========================================
$queryDanaMasuk = "
    SELECT 
        t.id, 
        u.id AS idnasabah, 
        u.nama_lengkap,
        u.no_hp,
        t.created_at, 
        t.jumlah AS nominal, 
        t.status,
        t.keterangan,
        t.kode_referensi
    FROM transactions t 
    JOIN wallets w ON t.penerima_wallet_id = w.id 
    JOIN users u ON w.user_id = u.id 
    WHERE t.tipe_transaksi = 'topup' 
    ORDER BY t.created_at DESC
";
$dana_masuk = $pdo->query($queryDanaMasuk)->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dana Masuk - ePay Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: #f4f7f6; color: #0f172a; }
        
        /* Navbar Styling */
        .navbar-admin { background: #ffffff !important; box-shadow: 0 4px 20px rgba(0,0,0,0.03); padding: 15px 0; }
        .navbar-brand { font-weight: 800; color: #10b981 !important; letter-spacing: -0.5px; }
        
        /* Card & Table Styling */
        .admin-card { border-radius: 24px; border: none; box-shadow: 0 10px 40px rgba(0,0,0,0.04); background: #ffffff; }
        .card-header-custom { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; border-radius: 24px 24px 0 0 !important; padding: 20px 24px; }
        
        .table-custom { vertical-align: middle; margin-bottom: 0; }
        .table-custom th { font-weight: 700; color: #64748b; background-color: #f8fafc; border-bottom: 2px solid #e2e8f0; padding: 18px 20px; font-size: 13px; text-transform: uppercase; letter-spacing: 0.5px; }
        .table-custom td { padding: 20px; border-bottom: 1px solid #f1f5f9; }
        
        /* Badges & Buttons */
        .status-badge { padding: 8px 16px; border-radius: 100px; font-weight: 700; font-size: 12px; display: inline-flex; align-items: center; }
        .badge-pending { background: #fffbeb; color: #d97706; border: 1px solid #fde68a; }
        .badge-success-custom { background: #ecfdf5; color: #10b981; border: 1px solid #a7f3d0; }
        .badge-danger-custom { background: #fef2f2; color: #ef4444; border: 1px solid #fecaca; }
        
        .btn-action { border-radius: 12px; font-weight: 700; padding: 8px 16px; font-size: 13px; transition: all 0.2s; }
        .btn-action:hover { transform: translateY(-2px); }
        .btn-approve { background: #10b981; color: white; border: none; box-shadow: 0 4px 10px rgba(16, 185, 129, 0.2); }
        .btn-approve:hover { background: #059669; color: white; }
        .btn-reject { background: white; color: #ef4444; border: 1px solid #fecaca; }
        .btn-reject:hover { background: #fef2f2; color: #dc2626; }
        
        .avatar-box { width: 42px; height: 42px; background: #e0e7ff; color: #4f46e5; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 16px; }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-admin sticky-top mb-5">
    <div class="container">
        <span class="navbar-brand fs-4">
            <i class="bi bi-wallet-fill me-2"></i>ePay <span class="text-dark">Admin</span>
        </span>
        <div class="d-flex gap-2">
            <a href="transfer.php" class="btn btn-light btn-sm fw-bold rounded-pill px-3 text-muted">
                <i class="bi bi-speedometer2 me-1"></i> Dasbor
            </a>
            <a href="list_member.php" class="btn btn-light btn-sm fw-bold rounded-pill px-3 text-muted">
                <i class="bi bi-people-fill me-1"></i> Member
            </a>
            <a href="dana_masuk.php" class="btn btn-success btn-sm fw-bold rounded-pill px-3 shadow-sm">
                <i class="bi bi-box-arrow-in-down me-1"></i> Dana Masuk
            </a>
        </div>
    </div>
</nav>

<div class="container mb-5">
    
    <div class="d-flex justify-content-between align-items-end mb-4">
        <div>
            <h3 class="fw-bold mb-1">Verifikasi Dana Masuk</h3>
            <p class="text-muted small mb-0">Pantau dan verifikasi setiap permintaan Top Up dari nasabah.</p>
        </div>
    </div>

    <?php if($pesan): ?>
        <div class="alert alert-<?= $tipe ?> alert-dismissible fade show border-0 shadow-sm rounded-4 d-flex align-items-center p-4 mb-4">
            <i class="bi <?= $tipe == 'success' ? 'bi-check-circle-fill text-success' : 'bi-exclamation-triangle-fill text-danger' ?> fs-3 me-3"></i>
            <div>
                <h6 class="fw-bold mb-0"><?= $tipe == 'success' ? 'Berhasil!' : 'Pemberitahuan' ?></h6>
                <div class="small opacity-75"><?= $pesan ?></div>
            </div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="card admin-card p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover table-custom">
                <thead>
                    <tr>
                        <th width="15%">ID Transaksi</th>
                        <th width="30%">Data Nasabah</th>
                        <th width="20%">Waktu Top Up</th>
                        <th width="15%">Nominal</th>
                        <th width="20%" class="text-center">Status & Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($dana_masuk)): ?>
                        <tr>
                            <td colspan="5" class="text-center py-5">
                                <div class="text-muted mb-2"><i class="bi bi-inbox fs-1 opacity-50"></i></div>
                                <h6 class="fw-bold text-muted">Belum Ada Transaksi</h6>
                                <p class="small text-muted">Antrean dana masuk saat ini kosong.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach($dana_masuk as $dm): 
                            // Format Waktu yang lebih modern
                            $tanggal = date('d M Y', strtotime($dm['created_at']));
                            $jam = date('H:i', strtotime($dm['created_at']));
                            
                            // Ekstrak info Bank dari keterangan jika ada
                            $info_bank = $dm['keterangan'] ? $dm['keterangan'] : 'Metode Pembayaran Tidak Diketahui';
                        ?>
                        <tr>
                            <!-- Kolom 1: ID -->
                            <td>
                                <div class="font-monospace fw-bold text-dark mb-1">#<?= $dm['id'] ?></div>
                                <div class="small text-muted font-monospace" style="font-size: 11px;"><?= $dm['kode_referensi'] ?></div>
                            </td>
                            
                            <!-- Kolom 2: Nasabah -->
                            <td>
                                <div class="d-flex align-items-center">
                                    <div class="avatar-box me-3 shadow-sm">
                                        <?= strtoupper(substr($dm['nama_lengkap'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <div class="fw-bold text-dark fs-6"><?= htmlspecialchars($dm['nama_lengkap']) ?></div>
                                        <div class="small text-muted mb-1"><i class="bi bi-telephone-fill me-1"></i><?= htmlspecialchars($dm['no_hp']) ?> (ID: <?= $dm['idnasabah'] ?>)</div>
                                        <span class="badge bg-light text-dark border"><i class="bi bi-bank me-1"></i><?= htmlspecialchars($info_bank) ?></span>
                                    </div>
                                </div>
                            </td>
                            
                            <!-- Kolom 3: Waktu -->
                            <td>
                                <div class="fw-bold text-dark"><i class="bi bi-calendar-event text-muted me-2"></i><?= $tanggal ?></div>
                                <div class="text-muted small mt-1"><i class="bi bi-clock text-muted me-2"></i><?= $jam ?> WIB</div>
                            </td>
                            
                            <!-- Kolom 4: Nominal -->
                            <td>
                                <div class="fw-bold text-success fs-5">Rp <?= number_format($dm['nominal'], 0, ',', '.') ?></div>
                            </td>
                            
                            <!-- Kolom 5: Aksi & Status -->
                            <td class="text-center">
                                <?php if($dm['status'] == 'pending'): ?>
                                    <div class="d-flex justify-content-center gap-2">
                                        <a href="dana_masuk.php?action=approve&id_trx=<?= $dm['id'] ?>" class="btn btn-action btn-approve" title="Setujui dan Tambahkan Saldo" onclick="return confirm('Setujui Top Up Rp <?= number_format($dm['nominal'], 0, ',', '.') ?> untuk <?= htmlspecialchars($dm['nama_lengkap']) ?>?')">
                                            <i class="bi bi-check-lg me-1"></i> Setujui
                                        </a>
                                        <a href="dana_masuk.php?action=reject&id_trx=<?= $dm['id'] ?>" class="btn btn-action btn-reject" title="Tolak Transaksi" onclick="return confirm('Anda yakin ingin menolak Top Up ini?')">
                                            <i class="bi bi-x-lg"></i>
                                        </a>
                                    </div>
                                <?php elseif($dm['status'] == 'berhasil'): ?>
                                    <div class="status-badge badge-success-custom">
                                        <i class="bi bi-check-circle-fill me-1"></i> Disetujui
                                    </div>
                                <?php else: ?>
                                    <div class="status-badge badge-danger-custom">
                                        <i class="bi bi-x-circle-fill me-1"></i> Ditolak
                                    </div>
                                <?php endif; ?>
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