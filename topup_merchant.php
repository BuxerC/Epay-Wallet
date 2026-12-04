<?php
session_start();

// Proteksi Halaman Merchant
if (!isset($_SESSION['user'])) {
    header("Location: login_merchant.php");
    exit();
}

$host = 'localhost'; $dbname = 'epay_db'; $username = 'root'; $password = ''; 
$pesan = ''; $tipe_pesan = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { 
    die("Koneksi Gagal: " . $e->getMessage()); 
}

$merchant_user = $_SESSION['user'];
$nama_merchant = $_SESSION['nama_merchant'];

// ==========================================
// PROSES TARIK DANA MERCHANT (WITHDRAWAL)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_tarik_merchant'])) {
    $no_hp_epay = trim($_POST['no_hp_epay']);
    $nominal = (int)$_POST['nominal_tarik'];
    $kode_referensi = 'WD-M-' . time() . rand(100, 999);

    try {
        $pdo->beginTransaction();

        // 1. Cek Saldo Merchant Saat Ini (Lock for Update)
        $stmtMerchant = $pdo->prepare("SELECT saldo FROM akun_merchant WHERE user = ? FOR UPDATE");
        $stmtMerchant->execute([$merchant_user]);
        $saldo_merchant = $stmtMerchant->fetchColumn() ?: 0;

        if ($nominal < 10000) {
            throw new Exception("Minimal penarikan dana adalah Rp 10.000.");
        }
        if ($saldo_merchant < $nominal) {
            throw new Exception("Saldo bonus merchant Anda tidak mencukupi.");
        }

        // 2. Cari ID Wallet tujuan berdasarkan nomor HP ePay user
        $stmtWallet = $pdo->prepare("SELECT w.id FROM wallets w JOIN users u ON w.user_id = u.id WHERE u.no_hp = ?");
        $stmtWallet->execute([$no_hp_epay]);
        $wallet_tujuan = $stmtWallet->fetch();

        if (!$wallet_tujuan) {
            throw new Exception("Nomor HP ePay tujuan tidak ditemukan atau belum terdaftar.");
        }
        $penerima_wallet_id = $wallet_tujuan['id'];

        // 3. Potong Saldo Merchant
        $stmtPotong = $pdo->prepare("UPDATE akun_merchant SET saldo = saldo - ? WHERE user = ?");
        $stmtPotong->execute([$nominal, $merchant_user]);

        // 4. Tambah Saldo ke Wallet ePay Tujuan
        $stmtTambah = $pdo->prepare("UPDATE wallets SET saldo = saldo + ? WHERE id = ?");
        $stmtTambah->execute([$nominal, $penerima_wallet_id]);

        // 5. Catat Riwayat Transaksi sebagai penambahan dana berhasil di sisi user
        $keterangan = "Pencairan Saldo Komisipon Merchant ($nama_merchant)";
        $stmtLog = $pdo->prepare("INSERT INTO transactions (kode_referensi, pengirim_wallet_id, penerima_wallet_id, jumlah, tipe_transaksi, status, keterangan) VALUES (?, NULL, ?, ?, 'topup', 'berhasil', ?)");
        $stmtLog->execute([$kode_referensi, $penerima_wallet_id, $nominal, $keterangan]);

        $pdo->commit();
        $pesan = "Penarikan sukses! Rp " . number_format($nominal, 0, ',', '.') . " berhasil ditransfer ke ePay ($no_hp_epay).";
        $tipe_pesan = "success";
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pesan = $e->getMessage();
        $tipe_pesan = "danger";
    }
}

// Ambil Saldo Merchant Terbaru untuk Ditampilkan di Dashboard
$stmtSaldo = $pdo->prepare("SELECT saldo FROM akun_merchant WHERE user = ?");
$stmtSaldo->execute([$merchant_user]);
$current_merchant_balance = $stmtSaldo->fetchColumn() ?: 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pipay - Merchant Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body { background-color: #f4f6f9; font-family: system-ui, -apple-system, sans-serif; }
        .merchant-header { background-color: #00529C; color: #FFD200; }
        .btn-topup { background-color: #FFD200; color: #00529C; font-weight: bold; }
        .btn-topup:hover { background-color: #e6bd00; color: #00529C; }
        .card { border: none; border-radius: 16px; }
        .balance-card { background: linear-gradient(135deg, #00529C 0%, #003b73 100%); color: white; }
    </style>
</head>
<body>

<nav class="navbar merchant-header shadow-sm">
    <div class="container">
        <a class="navbar-brand text-warning fw-bold" href="#">
            <i class="bi bi-shop"></i> Portal Merchant Pipay
        </a>
        <span class="navbar-text text-white">
            Kasir: <strong><?= htmlspecialchars($nama_merchant) ?> (<?= htmlspecialchars($merchant_user) ?>)</strong>
        </span>
    </div>
</nav>

<div class="container mt-5">
    
    <?php if ($pesan): ?>
        <div class="alert alert-<?= $tipe_pesan ?> alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i> <?= $pesan ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4 justify-content-center">
        
        <div class="col-md-5">
            <div class="card balance-card p-4 shadow mb-4">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small opacity-75 text-uppercase tracking-wider fw-bold">Saldo Komisi Merchant</span>
                    <i class="bi bi-wallet2 fs-4 text-warning"></i>
                </div>
                <h2 class="fw-bold mb-4">Rp <?= number_format($current_merchant_balance, 0, ',', '.') ?></h2>
                
                <button type="button" class="btn btn-warning w-100 py-3 fw-bold rounded-3 shadow-sm text-dark" data-bs-toggle="modal" data-bs-target="#modalWithdrawMerchant">
                    <i class="bi bi-cash-stack me-2"></i> Tarik Dana Ke Akun ePay
                </button>
            </div>
            
            <div class="card p-3 bg-white shadow-sm border">
                <h6 class="fw-bold mb-2 text-muted small">Informasi Merchant</h6>
                <p class="small mb-1 text-secondary">Setiap transaksi top-up pelanggan yang diproses, merchant otomatis mendapatkan keuntungan komisi admin sebesar <strong>Rp 2.500</strong> langsung masuk ke saldo di atas.</p>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card shadow h-100">
                <div class="card-header bg-white pt-3 border-0">
                    <h5 class="mb-0 text-center fw-bold text-primary">Form Top-Up Pelanggan</h5>
                </div>
                <div class="card-body p-4">
                    <form action="proses_topup.php" method="POST">
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-muted">No HP / ID Member Pipay</label>
                            <input type="text" name="no_hp" class="form-control py-2 rounded-3" placeholder="Contoh: 081276xxxxxx" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold small text-muted">Nominal Top-Up (Tunai)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold">Rp</span>
                                <input type="number" name="nominal" class="form-control py-2" placeholder="Contoh: 50000" required min="10000">
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold small text-muted">Biaya Admin Merchant</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light">Rp</span>
                                <input type="number" name="adm" class="form-control py-2" value="2500" readonly>
                            </div>
                            <small class="text-muted">Biaya admin tetap ditanggung oleh pelanggan.</small>
                        </div>

                        <input type="hidden" name="st" value="1">
                        <input type="hidden" name="namamerchant" value="<?= htmlspecialchars($nama_merchant) ?>">

                        <button type="submit" class="btn btn-topup w-100 py-3 rounded-3 shadow-sm text-uppercase">Proses Transaksi Masuk</button>
                    </form>
                </div>
            </div>
        </div>

    </div>
</div>

<div class="modal fade" id="modalWithdrawMerchant" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold text-primary mb-0"><i class="bi bi-arrow-up-right-circle-fill text-success me-2"></i>Pencairan Saldo Merchant</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="" method="POST">
                <div class="modal-body p-4">
                    <p class="text-muted small">Pindahkan saldo pendapatan bonus merchant Anda langsung ke akun ePay pribadi/tujuan secara instan.</p>
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-secondary">Nomor HP ePay Penerima</label>
                        <input type="text" name="no_hp_epay" class="form-control py-2 rounded-3" placeholder="Masukkan Nomor HP ePay tujuan" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-secondary">Nominal Penarikan (Rp)</label>
                        <input type="number" name="nominal_tarik" class="form-control py-2 fs-5 text-success fw-bold rounded-3" placeholder="0" min="10000" max="<?= $current_merchant_balance ?>" required>
                        <div class="form-text text-muted">Minimal penarikan Rp 10.000 (Maks: Rp <?= number_format($current_merchant_balance, 0, ',', '.') ?>)</div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light rounded-3 fw-medium" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="btn_tarik_merchant" class="btn btn-primary px-4 rounded-3 fw-bold">Konfirmasi Cairkan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>