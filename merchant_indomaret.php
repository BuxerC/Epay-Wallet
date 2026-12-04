<?php
session_start();

// Proteksi Halaman: Cek apakah sesi login kasir/merchant ada
if (!isset($_SESSION['user'])) {
    echo "<script>
            alert('Akses Ditolak! Sesi Anda telah berakhir atau Anda belum login.');
            window.location.href = 'login_merchant.php';
          </script>";
    exit;
}

$user_merchant = $_SESSION['user'];
$nama_merchant = $_SESSION['nama_merchant']; 

// ==========================================
// KONEKSI DATABASE & LOGIKA WITHDRAWAL
// ==========================================
$host = 'localhost'; $dbname = 'epay_db'; $db_username = 'root'; $db_password = ''; 
$pesan = ''; $tipe_pesan = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $db_username, $db_password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { 
    die("Koneksi Database Gagal: " . $e->getMessage()); 
}

// Proses Penarikan Dana Merchant ke ePay
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_tarik_merchant'])) {
    $no_hp_epay = trim($_POST['no_hp_epay']);
    $nominal = (int)$_POST['nominal_tarik'];
    $kode_referensi = 'WD-M-' . time() . rand(100, 999);

    try {
        $pdo->beginTransaction();

        $stmtMerchant = $pdo->prepare("SELECT saldo FROM akun_merchant WHERE user = ? FOR UPDATE");
        $stmtMerchant->execute([$user_merchant]);
        $saldo_merchant = $stmtMerchant->fetchColumn() ?: 0;

        if ($nominal < 10000) { throw new Exception("Minimal penarikan dana adalah Rp 10.000."); }
        if ($saldo_merchant < $nominal) { throw new Exception("Saldo komisi merchant Anda tidak mencukupi."); }

        $stmtWallet = $pdo->prepare("SELECT w.id FROM wallets w JOIN users u ON w.user_id = u.id WHERE u.no_hp = ?");
        $stmtWallet->execute([$no_hp_epay]);
        $wallet_tujuan = $stmtWallet->fetch(PDO::FETCH_ASSOC);

        if (!$wallet_tujuan) { throw new Exception("Nomor HP ePay tujuan tidak ditemukan/belum terdaftar."); }
        $penerima_wallet_id = $wallet_tujuan['id'];

        $stmtPotong = $pdo->prepare("UPDATE akun_merchant SET saldo = saldo - ? WHERE user = ?");
        $stmtPotong->execute([$nominal, $user_merchant]);

        $stmtTambah = $pdo->prepare("UPDATE wallets SET saldo = saldo + ? WHERE id = ?");
        $stmtTambah->execute([$nominal, $penerima_wallet_id]);

        $keterangan = "Pencairan Saldo Komisi Merchant ($nama_merchant)";
        $stmtLog = $pdo->prepare("INSERT INTO transactions (kode_referensi, pengirim_wallet_id, penerima_wallet_id, jumlah, tipe_transaksi, status, keterangan) VALUES (?, NULL, ?, ?, 'topup', 'berhasil', ?)");
        $stmtLog->execute([$kode_referensi, $penerima_wallet_id, $nominal, $keterangan]);

        $pdo->commit();
        $pesan = "Penarikan sukses! Rp " . number_format($nominal, 0, ',', '.') . " ditransfer ke akun ePay ($no_hp_epay).";
        $tipe_pesan = "success";
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pesan = $e->getMessage();
        $tipe_pesan = "danger";
    }
}

// Ambil Saldo Merchant Terbaru
$stmtSaldo = $pdo->prepare("SELECT saldo FROM akun_merchant WHERE user = ?");
$stmtSaldo->execute([$user_merchant]);
$current_merchant_balance = $stmtSaldo->fetchColumn() ?: 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Merchant Portal - <?php echo htmlspecialchars($nama_merchant); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        :root { --bg-color: #f4f7f6; --merchant-primary: #00529C; --merchant-accent: #FFD200; --merchant-danger: #ED1C24; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--bg-color); color: #0f172a; }
        
        .navbar-merchant { background: #fff !important; box-shadow: 0 4px 20px rgba(0,0,0,0.03); padding: 15px 0; }
        .navbar-brand { font-weight: 800; font-size: 24px; color: var(--merchant-primary) !important; letter-spacing: -1px; }
        
        .wallet-card { background: linear-gradient(135deg, #00529C 0%, #003b73 100%); color: white; border-radius: 24px; position: relative; overflow: hidden; padding: 28px; border: none; box-shadow: 0 15px 35px rgba(0, 82, 156, 0.2); }
        .wallet-card::before { content: ""; position: absolute; width: 250px; height: 250px; background: rgba(255,255,255,0.05); border-radius: 50%; top: -80px; right: -80px; }
        
        .form-card { background: #fff; border-radius: 24px; border: none; padding: 28px; box-shadow: 0 10px 30px rgba(0,0,0,0.03); height: 100%; display: flex; flex-direction: column; }
        
        .input-group-custom { display: flex; align-items: stretch; width: 100%; margin-bottom: 20px; transition: all 0.3s; }
        .input-group-custom .input-group-text { background: #f8fafc; border: 2px solid #f1f5f9; border-right: none; border-radius: 16px 0 0 16px; padding: 14px 18px; font-weight: 700; color: #64748b; }
        .input-group-custom .custom-input { border-radius: 0 16px 16px 0; border: 2px solid #f1f5f9; border-left: none; background: #f8fafc; font-weight: 600; padding: 14px 18px 14px 0; width: 100%; color: #0f172a; }
        .input-group-custom:focus-within .input-group-text, .input-group-custom:focus-within .custom-input { border-color: var(--merchant-primary); background: #fff; box-shadow: none; outline: none; }
        
        .custom-input-single { border-radius: 16px; padding: 14px 18px; border: 2px solid #f1f5f9; background: #f8fafc; font-weight: 600; width: 100%; margin-bottom: 20px; transition: all 0.3s; }
        .custom-input-single:focus { border-color: var(--merchant-primary); background: #fff; box-shadow: none; outline: none; }

        .btn-action { border-radius: 16px; padding: 16px; font-weight: 700; border: none; transition: all 0.3s; display: flex; align-items: center; justify-content: center; gap: 8px; }
        .btn-action:hover { transform: translateY(-2px); color: white; }
        .btn-topup { background: var(--merchant-danger); color: white; box-shadow: 0 8px 20px rgba(237, 28, 36, 0.25); }
        .btn-topup:hover { background: #c9161e; box-shadow: 0 12px 25px rgba(237, 28, 36, 0.35); }
        .btn-qris { background: #0f172a; color: white; box-shadow: 0 8px 20px rgba(15, 23, 42, 0.25); }
        .btn-qris:hover { background: #1e293b; box-shadow: 0 12px 25px rgba(15, 23, 42, 0.35); }
        .btn-withdraw { background: var(--merchant-accent); color: var(--merchant-primary); box-shadow: 0 8px 20px rgba(255, 210, 0, 0.25); }
        .btn-withdraw:hover { background: #e6bd00; box-shadow: 0 12px 25px rgba(255, 210, 0, 0.35); }
    </style>
</head>
<body>

<nav class="navbar navbar-merchant sticky-top mb-4">
    <div class="container-xl px-4">
        <a class="navbar-brand d-flex align-items-center" href="#">
            <i class="bi bi-shop fs-3 me-2 text-warning"></i> 
            <span>ePay. <span style="color: #64748b; font-weight: 500;">Merchant</span></span>
        </a>
        <div class="d-flex align-items-center">
            <div class="text-end d-none d-md-block me-3">
                <div class="fw-bold fs-6" style="color: #0f172a;"><?php echo htmlspecialchars($nama_merchant); ?></div>
                <div class="text-muted font-monospace small"><i class="bi bi-person-badge me-1"></i><?php echo htmlspecialchars($user_merchant); ?></div>
            </div>
            <a href="logout_merchant.php" class="btn btn-light text-danger fw-bold rounded-pill px-4 shadow-sm border">
                <i class="bi bi-box-arrow-right me-1"></i>Keluar
            </a>
        </div>
    </div>
</nav>

<div class="container-xl px-4 mb-5">
    
    <?php if ($pesan): ?>
        <div class="alert alert-<?= $tipe_pesan ?> alert-dismissible fade show shadow-sm rounded-4 border-0 p-3 mb-4 d-flex align-items-center fw-medium" role="alert">
            <i class="bi <?= $tipe_pesan == 'success' ? 'bi-check-circle-fill text-success' : 'bi-exclamation-triangle-fill text-danger' ?> fs-4 me-3"></i> 
            <?= $pesan ?>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- TATA LETAK 3 KOLOM MENYAMPING (GAYA DESKTOP) -->
    <div class="row g-4 align-items-stretch">
        
        <!-- KOLOM 1: INFO KOMISI -->
        <div class="col-lg-3 col-md-12">
            <div class="wallet-card mb-4">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small opacity-75 text-uppercase fw-bold" style="letter-spacing: 1px;">Saldo Komisi</span>
                    <i class="bi bi-wallet2 fs-4 text-warning"></i>
                </div>
                <h2 class="fw-bolder mb-4" style="font-size: 2.2rem; letter-spacing: -1px;">Rp <?= number_format($current_merchant_balance, 0, ',', '.') ?></h2>
                
                <button class="btn btn-action btn-withdraw w-100" data-bs-toggle="modal" data-bs-target="#withdrawModal">
                    <i class="bi bi-cash-stack"></i> Tarik Ke ePay
                </button>
            </div>
            
            <div class="bg-white p-4 rounded-4 shadow-sm border-0 h-auto">
                <h6 class="fw-bold mb-2 text-dark"><i class="bi bi-info-circle-fill text-primary me-2"></i>Informasi</h6>
                <p class="small text-muted mb-0 lh-lg">
                    Setiap transaksi <b>Top-Up</b> pelanggan yang Anda proses, merchant mendapatkan komisi admin sebesar <strong class="text-success">Rp 2.500</strong>.
                </p>
            </div>
        </div>

        <!-- KOLOM 2: FORM TOP-UP -->
        <div class="col-lg-4 col-md-6">
            <div class="form-card">
                <div class="mb-4">
                    <h5 class="fw-bolder text-dark mb-1"><i class="bi bi-box-arrow-in-down me-2" style="color: var(--merchant-danger);"></i>Top-Up Pelanggan</h5>
                    <p class="text-muted small">Layanan setor tunai untuk nasabah ePay.</p>
                </div>
                
                <form action="proses_topup.php" method="POST" class="mt-auto">
                    <label class="form-label fw-bold text-muted small ms-1">No. HP Pelanggan</label>
                    <div class="input-group-custom">
                        <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                        <input type="number" name="no_hp" class="custom-input" placeholder="08123456789" required autocomplete="off">
                    </div>

                    <label class="form-label fw-bold text-muted small ms-1">Nominal Uang Tunai</label>
                    <div class="input-group-custom">
                        <span class="input-group-text">Rp</span>
                        <input type="number" name="nominal" class="custom-input text-dark fw-bold fs-5" placeholder="50000" min="10000" step="1000" required>
                    </div>

                    <label class="form-label fw-bold text-muted small ms-1">Biaya Admin (Otomatis)</label>
                    <div class="input-group-custom mb-4">
                        <span class="input-group-text">Rp</span>
                        <input type="number" name="adm" class="custom-input text-muted" value="2500" readonly style="background-color: #e2e8f0;">
                    </div>

                    <input type="hidden" name="st" value="1">
                    <input type="hidden" name="namamerchant" value="<?php echo htmlspecialchars($nama_merchant); ?>">

                    <button type="submit" class="btn btn-action btn-topup w-100 fs-6" onclick="return confirm('Apakah Nomor HP dan Nominal sudah benar?');">
                        Proses Top-Up <i class="bi bi-arrow-right"></i>
                    </button>
                </form>
            </div>
        </div>

        <!-- KOLOM 3: QRIS GENERATOR -->
        <div class="col-lg-5 col-md-6">
            <div class="form-card">
                <div class="mb-4">
                    <h5 class="fw-bolder text-dark mb-1"><i class="bi bi-qr-code-scan me-2 text-primary"></i>QRIS Kasir Dinamis</h5>
                    <p class="text-muted small">Buat kode QR instan untuk pembayaran belanja.</p>
                </div>
                
                <div class="row g-2">
                    <div class="col-sm-6">
                        <label class="form-label fw-bold text-muted small ms-1">Tagihan Belanja</label>
                        <div class="input-group-custom">
                            <span class="input-group-text">Rp</span>
                            <input type="number" id="qris_nominal" class="custom-input text-dark fw-bold" placeholder="25000" min="1000" required>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label fw-bold text-muted small ms-1">No. Struk (Opsional)</label>
                        <input type="text" id="qris_invoice" class="custom-input-single" placeholder="Auto-generate">
                    </div>
                </div>

                <button type="button" class="btn btn-action btn-qris w-100 fs-6 mt-2" onclick="buatQRISDinamis()">
                    <i class="bi bi-upc-scan"></i> Tampilkan QRIS
                </button>

                <!-- Area Tampilan Gambar QRIS -->
                <div id="box_tampilan_qris" class="text-center mt-4 d-none p-4 rounded-4 bg-light border border-2 border-white shadow-sm">
                    <div class="bg-white p-3 d-inline-block rounded-4 shadow-sm border mb-3">
                        <img id="gambar_qris_tagihan" src="" alt="QRIS Dinamis" style="max-width: 100%; height: 200px;">
                    </div>
                    <h2 class="fw-bolder text-primary mb-1" id="info_qris_nominal">Rp 0</h2>
                    <div class="text-muted font-monospace small bg-white d-inline-block px-3 py-1 rounded-pill border" id="info_qris_invoice">INV-xxxxxx</div>
                    
                    <button type="button" class="btn btn-sm btn-light text-danger fw-bold rounded-pill px-4 mt-3 border shadow-sm" onclick="tutupQRIS()">
                        <i class="bi bi-x-circle me-1"></i> Tutup QRIS
                    </button>
                </div>

            </div>
        </div>
        
    </div>
</div>

<!-- MODAL TARIK KOMISI -->
<div class="modal fade" id="withdrawModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold text-dark mb-0"><i class="bi bi-arrow-up-right-circle-fill text-warning me-2"></i>Tarik Komisi Merchant</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="" method="POST">
                <div class="modal-body p-4">
                    <p class="text-muted small mb-4">Pindahkan saldo komisi ke akun pelanggan ePay pribadi Anda secara instan.</p>
                    
                    <label class="form-label small fw-bold text-muted ms-1">Nomor HP ePay Tujuan</label>
                    <div class="input-group-custom">
                        <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                        <input type="number" name="no_hp_epay" class="custom-input" placeholder="0812xxxxxx" required>
                    </div>
                    
                    <label class="form-label small fw-bold text-muted ms-1">Nominal Penarikan</label>
                    <div class="input-group-custom mb-1">
                        <span class="input-group-text">Rp</span>
                        <input type="number" name="nominal_tarik" class="custom-input text-success fw-bold fs-5" placeholder="0" min="10000" max="<?= $current_merchant_balance ?>" required>
                    </div>
                    <div class="form-text text-muted ms-1">Minimal: Rp 10.000 | Maksimal: Rp <?= number_format($current_merchant_balance, 0, ',', '.') ?></div>
                </div>
                <div class="modal-footer border-0 pt-0 px-4 pb-4">
                    <button type="button" class="btn btn-light rounded-pill px-4 fw-bold" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="btn_tarik_merchant" class="btn btn-action btn-withdraw px-4 rounded-pill">Konfirmasi Cairkan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // ==========================================
    // FUNGSI GENERATOR QRIS MERCHANT DINAMIS
    // ==========================================
    function buatQRISDinamis() {
        const nominalInput = document.getElementById('qris_nominal').value;
        let invoiceInput = document.getElementById('qris_invoice').value;
        
        const namaMerchant = "<?php echo addslashes($nama_merchant); ?>"; 

        if (!nominalInput || parseInt(nominalInput) <= 0) {
            alert('Mohon masukkan nominal tagihan belanja terlebih dahulu!');
            return;
        }

        if (!invoiceInput.trim()) {
            invoiceInput = 'INV-' + Math.floor(Date.now() / 1000);
            document.getElementById('qris_invoice').value = invoiceInput;
        }

        const rawQrisData = `MERCHANT:${namaMerchant}:${nominalInput}:${invoiceInput}`;
        const apiUrl = `https://api.qrserver.com/v1/create-qr-code/?size=250x250&margin=10&data=${encodeURIComponent(rawQrisData)}`;

        document.getElementById('gambar_qris_tagihan').src = apiUrl;
        document.getElementById('info_qris_nominal').innerText = "Rp " + parseInt(nominalInput).toLocaleString('id-ID');
        document.getElementById('info_qris_invoice').innerText = invoiceInput;

        document.getElementById('box_tampilan_qris').classList.remove('d-none');
    }

    function tutupQRIS() {
        document.getElementById('box_tampilan_qris').classList.add('d-none');
        document.getElementById('qris_nominal').value = '';
        document.getElementById('qris_invoice').value = '';
        document.getElementById('gambar_qris_tagihan').src = '';
    }
</script>
</body>
</html>