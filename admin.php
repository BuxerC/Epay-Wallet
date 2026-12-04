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
} catch (PDOException $e) { die("Koneksi Gagal."); }

$pesan = ''; $tipe = '';

// Notifikasi
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'deleted') { $pesan = "Transaksi berhasil dihapus."; $tipe = "warning"; }
    elseif ($_GET['status'] == 'approved') { $pesan = "Top Up berhasil disetujui. Saldo ditambahkan ke user."; $tipe = "success"; }
    elseif ($_GET['status'] == 'rejected') { $pesan = "Permintaan Top Up berhasil ditolak."; $tipe = "danger"; }
    elseif ($_GET['status'] == 'error') { $pesan = "Terjadi kesalahan sistem."; $tipe = "danger"; }
}

// ==========================================
// 1. LOGIKA VERIFIKASI TOP UP
// ==========================================
if (isset($_GET['action_topup']) && isset($_GET['id_trx'])) {
    $id_trx = $_GET['id_trx'];
    $action = $_GET['action_topup'];

    try {
        $pdo->beginTransaction();

        $stmtTrx = $pdo->prepare("SELECT * FROM transactions WHERE id = ? AND status = 'pending' FOR UPDATE");
        $stmtTrx->execute([$id_trx]);
        $trx = $stmtTrx->fetch();

        if ($trx) {
            if ($action == 'approve') {
                $stmtWallet = $pdo->prepare("UPDATE wallets SET saldo = saldo + ? WHERE id = ?");
                $stmtWallet->execute([$trx['jumlah'], $trx['penerima_wallet_id']]);

                // CONCAT digunakan agar info Bank dan Total Bayar tidak hilang, melainkan ditambah "[Disetujui]"
                $stmtUpdateTrx = $pdo->prepare("UPDATE transactions SET status = 'berhasil', keterangan = CONCAT(keterangan, ' [Disetujui]') WHERE id = ?");
                $stmtUpdateTrx->execute([$id_trx]);

                $pdo->commit();
                header("Location: admin.php?status=approved");
                exit();
            } elseif ($action == 'reject') {
                $stmtUpdateTrx = $pdo->prepare("UPDATE transactions SET status = 'gagal', keterangan = CONCAT(keterangan, ' [Ditolak]') WHERE id = ?");
                $stmtUpdateTrx->execute([$id_trx]);

                $pdo->commit();
                header("Location: admin.php?status=rejected");
                exit();
            }
        } else {
            throw new Exception("Transaksi tidak ditemukan.");
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        header("Location: admin.php?status=error");
        exit();
    }
}

// ==========================================
// 2. LOGIKA HAPUS TRANSAKSI
// ==========================================
if (isset($_GET['delete_trx'])) {
    $id_trx = $_GET['delete_trx'];
    $stmt = $pdo->prepare("DELETE FROM transactions WHERE id = ?");
    $stmt->execute([$id_trx]);
    header("Location: admin.php?status=deleted");
    exit();
}

// ==========================================
// 3. LOGIKA ADJUSTMENT SALDO
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_adjust'])) {
    $target_user_id = $_POST['target_user_id'];
    $amount = $_POST['amount'];
    $action = $_POST['action']; 
    $keterangan = $_POST['keterangan'];

    try {
        $pdo->beginTransaction();
        
        if ($action == 'add') {
            $sql = "UPDATE wallets SET saldo = saldo + ? WHERE user_id = ?";
            $log_type = 'topup';
        } else {
            $sql = "UPDATE wallets SET saldo = saldo - ? WHERE user_id = ?";
            $log_type = 'withdrawal';
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$amount, $target_user_id]);

        $ref = 'ADM-' . time();
        if ($action == 'add') {
            $stmtLog = $pdo->prepare("INSERT INTO transactions (kode_referensi, penerima_wallet_id, jumlah, tipe_transaksi, status, keterangan) VALUES (?, (SELECT id FROM wallets WHERE user_id = ?), ?, ?, 'berhasil', ?)");
        } else {
            $stmtLog = $pdo->prepare("INSERT INTO transactions (kode_referensi, pengirim_wallet_id, jumlah, tipe_transaksi, status, keterangan) VALUES (?, (SELECT id FROM wallets WHERE user_id = ?), ?, ?, 'berhasil', ?)");
        }
        
        $stmtLog->execute([$ref, $target_user_id, $amount, $log_type, "[ADMIN] " . $keterangan]);

        $pdo->commit();
        $pesan = "Saldo Berhasil Diperbarui!"; $tipe = "success";
    } catch (Exception $e) {
        $pdo->rollBack();
        $pesan = "Gagal: " . $e->getMessage(); $tipe = "danger";
    }
}

// ==========================================
// 4. AMBIL DATA UNTUK TABEL
// ==========================================
$pending_topups = $pdo->query("
    SELECT t.*, un.nama_lengkap as penerima, un.no_hp 
    FROM transactions t 
    JOIN wallets wn ON t.penerima_wallet_id = wn.id 
    JOIN users un ON wn.user_id = un.id 
    WHERE t.tipe_transaksi = 'topup' AND t.status = 'pending' 
    ORDER BY t.created_at ASC
")->fetchAll(PDO::FETCH_ASSOC);

$all_trx = $pdo->query("
    SELECT t.*, up.nama_lengkap as pengirim, un.nama_lengkap as penerima 
    FROM transactions t 
    LEFT JOIN wallets wp ON t.pengirim_wallet_id = wp.id LEFT JOIN users up ON wp.user_id = up.id
    LEFT JOIN wallets wn ON t.penerima_wallet_id = wn.id LEFT JOIN users un ON wn.user_id = un.id
    ORDER BY t.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

// MENGAMBIL NO HP DITAMBAHKAN DI SINI
$all_users = $pdo->query("SELECT u.id, u.nama_lengkap, u.no_hp, w.saldo FROM users u JOIN wallets w ON u.id = w.user_id ORDER BY u.nama_lengkap ASC")->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Admin Panel - ePay</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: #f8fafc; }
        .admin-card { border-radius: 20px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.05); }
        .table-custom { font-size: 13px; vertical-align: middle; }
        .table-custom th { background-color: #f1f5f9; color: #475569; font-weight: 700; border-bottom: 2px solid #e2e8f0; }
    </style>
</head>
<body>

<nav class="navbar navbar-dark bg-dark mb-4 py-3">
    <div class="container">
        <span class="navbar-brand fw-bold">
            <i class="bi bi-shield-lock-fill me-2 text-warning"></i>ePay Admin Panel
        </span>
        <div class="d-flex gap-2">
            <a href="dana_masuk.php" class="btn btn-outline-success btn-sm fw-bold">
    <i class="bi bi-box-arrow-in-down me-1"></i> Dana Masuk
</a>
            <a href="list_member.php" class="btn btn-outline-info btn-sm fw-bold">
                <i class="bi bi-people-fill me-1"></i> Kelola Member
            </a>
            <a href="transfer.php" class="btn btn-outline-light btn-sm fw-bold">
                <i class="bi bi-speedometer2 me-1"></i> Dashboard
            </a>
        </div>
    </div>
</nav>

<div class="container mb-5">
    
    <?php if($pesan): ?>
        <div class="alert alert-<?= $tipe ?> alert-dismissible fade show">
            <?= $pesan ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- KOLOM KIRI: KONTROL SALDO MANUAL -->
        <div class="col-lg-4">
            <div class="card admin-card p-4">
                <h6 class="fw-bold mb-3">Kontrol Saldo Manual</h6>
                <form action="" method="POST">
                    <div class="mb-3">
                        <label class="small fw-bold">Pilih User (No HP - Nama)</label>
                        <select name="target_user_id" class="form-select shadow-none" required>
                            <option value="" disabled selected>-- Pilih Pengguna --</option>
                            <?php foreach($all_users as $u): ?>
                                <!-- DI SINI TAMPILAN DROPDOWN DIUBAH MENJADI NO HP - NAMA -->
                                <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['no_hp']) ?> - <?= htmlspecialchars($u['nama_lengkap']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="small fw-bold">Nominal</label>
                        <input type="number" name="amount" class="form-control shadow-none" required>
                    </div>
                    <div class="mb-3">
                        <label class="small fw-bold">Tindakan</label>
                        <div class="d-flex gap-2">
                            <input type="radio" name="action" value="add" id="add" checked> <label for="add" class="me-3">Tambah</label>
                            <input type="radio" name="action" value="sub" id="sub"> <label for="sub">Kurangi</label>
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="small fw-bold">Alasan/Keterangan</label>
                        <input type="text" name="keterangan" class="form-control shadow-none" required placeholder="Contoh: Bonus Event">
                    </div>
                    <button type="submit" name="btn_adjust" class="btn btn-primary w-100 fw-bold">Eksekusi Perubahan</button>
                </form>
            </div>
        </div>

        <!-- KOLOM KANAN: TABEL TRANSAKSI -->
        <div class="col-lg-8">
            
            <!-- TABEL PERMINTAAN TOP UP -->
            <div class="card admin-card p-0 overflow-hidden mb-4 border border-warning">
                <div class="card-header bg-warning text-dark p-3 border-0 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0"><i class="bi bi-bell-fill me-2"></i>Permintaan Top Up</h6>
                    <?php if(count($pending_topups) > 0): ?>
                        <span class="badge bg-danger rounded-pill fs-6"><?= count($pending_topups) ?> Baru</span>
                    <?php endif; ?>
                </div>
                <div class="table-responsive">
                    <table class="table table-custom mb-0">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Data Pengguna & Bank</th>
                                <th>Saldo Diminta</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($pending_topups)): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">
                                        <i class="bi bi-check-circle-fill text-success fs-3 d-block mb-2"></i> Semua top up sudah diproses.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach($pending_topups as $pt): ?>
                                <tr>
                                    <td class="text-muted"><?= date('d/m H:i', strtotime($pt['created_at'])) ?></td>
                                    <td>
                                        <div class="fw-bold"><?= htmlspecialchars($pt['penerima']) ?> <span class="text-muted small fw-normal">(<?= htmlspecialchars($pt['no_hp']) ?>)</span></div>
                                        <span class="badge bg-light border text-dark mt-1"><i class="bi bi-bank me-1"></i> <?= htmlspecialchars($pt['keterangan']) ?></span>
                                    </td>
                                    <td class="fw-bold text-success fs-6">
                                        Rp <?= number_format($pt['jumlah'], 0, ',', '.') ?>
                                    </td>
                                    <td class="text-center">
                                        <a href="admin.php?action_topup=approve&id_trx=<?= $pt['id'] ?>" class="btn btn-sm btn-success fw-bold px-3 me-1 mb-1" onclick="return confirm('Setujui permintaan Top Up sebesar Rp <?= number_format($pt['jumlah'], 0, ',', '.') ?>?')">
                                            <i class="bi bi-check-lg"></i>
                                        </a>
                                        <a href="admin.php?action_topup=reject&id_trx=<?= $pt['id'] ?>" class="btn btn-sm btn-outline-danger px-3 mb-1" onclick="return confirm('Tolak Top Up ini?')">
                                            <i class="bi bi-x-lg"></i>
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TABEL RIWAYAT GLOBAL -->
            <div class="card admin-card p-0 overflow-hidden">
                <div class="card-header bg-white p-3 border-0">
                    <h6 class="fw-bold mb-0">Semua Riwayat Transaksi Global</h6>
                </div>
                <div class="table-responsive">
                    <table class="table table-custom mb-0">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Ref / Status</th>
                                <th>Pengirim -> Penerima</th>
                                <th>Jumlah</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($all_trx as $t): 
                                $bg_status = 'bg-secondary';
                                if($t['status'] == 'berhasil') $bg_status = 'bg-success';
                                elseif($t['status'] == 'pending') $bg_status = 'bg-warning text-dark';
                                elseif($t['status'] == 'gagal' || $t['status'] == 'ditolak') $bg_status = 'bg-danger';
                            ?>
                            <tr>
                                <td><?= date('d/m H:i', strtotime($t['created_at'])) ?></td>
                                <td>
                                    <div class="font-monospace text-muted small"><?= $t['kode_referensi'] ?></div>
                                    <span class="badge <?= $bg_status ?> fw-medium" style="font-size: 10px;"><?= strtoupper($t['status']) ?></span>
                                </td>
                                <td>
                                    <span class="fw-bold"><?= $t['pengirim'] ?: 'ADMIN' ?></span> ➔ 
                                    <span class="fw-bold"><?= $t['penerima'] ?: 'ADMIN' ?></span>
                                    <?php if($t['tipe_transaksi'] == 'topup'): ?>
                                        <div class="badge bg-info text-white" style="font-size: 10px;">TOP UP</div>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-bold <?= $t['pengirim_wallet_id'] ? 'text-danger' : 'text-success' ?>">
                                    Rp <?= number_format($t['jumlah'], 0, ',', '.') ?>
                                </td>
                                <td>
                                    <a href="admin.php?delete_trx=<?= $t['id'] ?>" class="btn btn-sm btn-outline-danger py-0" onclick="return confirm('Hapus transaksi ini? Saldo tidak akan kembali secara otomatis.')"><i class="bi bi-trash"></i></a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>