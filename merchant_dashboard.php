<?php
session_start();
if (!isset($_SESSION['merchant_id'])) {
    header("Location: merchant_login.php");
    exit();
}

$host = 'localhost'; $dbname = 'epay_db'; $username = 'root'; $password = '';
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Koneksi Gagal.");
}

$merchant_id = $_SESSION['merchant_id'];
$merchant_name = $_SESSION['merchant_name'];
$merchant_code = $_SESSION['merchant_code'];

$pesan = ''; $tipe_pesan = '';

// LOGIKA: MERCHANT TOP UP SALDO PELANGGAN
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_topup_pelanggan'])) {
    $hp_pelanggan = trim($_POST['hp_pelanggan']);
    $jumlah = $_POST['jumlah'];
    $pin_input = trim($_POST['pin']);
    $kode_referensi = 'TOPM-' . time() . rand(10,99);

    try {
        $pdo->beginTransaction();

        // 1. Cek PIN Merchant
        $stmtCekPin = $pdo->prepare("SELECT pin FROM users WHERE id = ?");
        $stmtCekPin->execute([$merchant_id]);
        $merchant_data = $stmtCekPin->fetch(PDO::FETCH_ASSOC);

        if (!$merchant_data || (!password_verify($pin_input, $merchant_data['pin']) && $pin_input !== $merchant_data['pin'])) {
            throw new Exception("PIN keamanan Anda salah.");
        }

        // 2. Cek Saldo Merchant
        $stmtMyWallet = $pdo->prepare("SELECT id, saldo FROM wallets WHERE user_id = ? FOR UPDATE");
        $stmtMyWallet->execute([$merchant_id]);
        $myWallet = $stmtMyWallet->fetch(PDO::FETCH_ASSOC);

        if ($myWallet['saldo'] < $jumlah) throw new Exception("Saldo Kasir Anda tidak mencukupi untuk top up.");

        // 3. Cek Penerima
        $stmtCekPenerima = $pdo->prepare("SELECT id FROM users WHERE no_hp = ?");
        $stmtCekPenerima->execute([$hp_pelanggan]);
        $targetUser = $stmtCekPenerima->fetch(PDO::FETCH_ASSOC);

        if (!$targetUser) throw new Exception("Nomor HP Pelanggan tidak terdaftar di E-Pay.");
        if ($merchant_id == $targetUser['id']) throw new Exception("Tidak bisa top up ke akun Anda sendiri.");

        // 4. Update Saldo
        $stmtTargetWallet = $pdo->prepare("SELECT id FROM wallets WHERE user_id = ? FOR UPDATE");
        $stmtTargetWallet->execute([$targetUser['id']]);
        $targetWallet = $stmtTargetWallet->fetch(PDO::FETCH_ASSOC);

        $pdo->prepare("UPDATE wallets SET saldo = saldo - ? WHERE id = ?")->execute([$jumlah, $myWallet['id']]);
        $pdo->prepare("UPDATE wallets SET saldo = saldo + ? WHERE id = ?")->execute([$jumlah, $targetWallet['id']]);

        // 5. Catat Transaksi
        $keterangan = "Top Up Tunai via Kasir " . $merchant_name;
        $stmtLog = $pdo->prepare("INSERT INTO transactions (kode_referensi, pengirim_wallet_id, penerima_wallet_id, jumlah, tipe_transaksi, status, keterangan) VALUES (?, ?, ?, ?, 'topup', 'berhasil', ?)");
        $stmtLog->execute([$kode_referensi, $myWallet['id'], $targetWallet['id'], $jumlah, $keterangan]);

        $pdo->commit();
        $pesan = "Berhasil! Saldo pelanggan telah ditambahkan.";
        $tipe_pesan = "success";
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pesan = $e->getMessage();
        $tipe_pesan = "danger";
    }
}

// Ambil Wallet ID dan Saldo Merchant
$stmtWallet = $pdo->prepare("SELECT id, saldo FROM wallets WHERE user_id = ?");
$stmtWallet->execute([$merchant_id]);
$myWallet = $stmtWallet->fetch(PDO::FETCH_ASSOC);
$my_wallet_id = $myWallet['id'];

// Riwayat Global (Masuk dan Keluar)
$queryHistory = "SELECT t.*, 
                 up.nama_lengkap as pengirim_nama, 
                 un.nama_lengkap as penerima_nama 
                 FROM transactions t 
                 LEFT JOIN wallets wp ON t.pengirim_wallet_id = wp.id LEFT JOIN users up ON wp.user_id = up.id 
                 LEFT JOIN wallets wn ON t.penerima_wallet_id = wn.id LEFT JOIN users un ON wn.user_id = un.id 
                 WHERE t.penerima_wallet_id = ? OR t.pengirim_wallet_id = ? 
                 ORDER BY t.created_at DESC LIMIT 20";
$stmtHistory = $pdo->prepare($queryHistory);
$stmtHistory->execute([$my_wallet_id, $my_wallet_id]);
$history = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);

// Logout Handler
if(isset($_GET['logout'])){
    session_destroy();
    header("Location: merchant_login.php"); exit();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Panel Merchant - E Pay</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <script src="https://unpkg.com/html5-qrcode"></script>
    <style>
        body { font-family: 'Poppins', sans-serif; background: #f8fafc; color: #0f172a; }
        .navbar-custom { background: #fff; border-bottom: 1px solid #e2e8f0; padding: 15px 0; }
        .modern-card { background: #fff; border-radius: 24px; padding: 30px; box-shadow: 0 10px 30px rgba(0,0,0,0.02); border: 1px solid #f1f5f9; }
        .income-card { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; border-radius: 24px; padding: 30px; box-shadow: 0 15px 30px rgba(16, 185, 129, 0.2); }
        .qr-box { border: 3px dashed #e2e8f0; border-radius: 20px; padding: 20px; text-align: center; background: #fff; }
        .table-custom thead th { background: transparent; color: #64748b; font-weight: 600; border-bottom: 2px solid #f1f5f9; text-transform: uppercase; font-size: 12px; letter-spacing: 1px; }
        .table-custom tbody td { vertical-align: middle; border-bottom: 1px solid #f1f5f9; font-weight: 500; }
        
        .custom-input { border-radius: 16px; padding: 14px 20px; border: 2px solid #f1f5f9; background: #f8fafc; font-weight: 500; }
        .custom-input:focus { border-color: #10b981; background: #fff; box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.1); outline: none; }
    </style>
</head>
<body>

<nav class="navbar navbar-custom mb-4 sticky-top">
    <div class="container d-flex justify-content-between align-items-center" style="max-width: 1000px;">
        <h4 class="fw-bold text-success mb-0"><i class="bi bi-shop me-2"></i>E-Pay Merchant</h4>
        <a href="?logout=true" class="btn btn-light text-danger fw-bold rounded-pill px-4 shadow-sm border">Keluar</a>
    </div>
</nav>

<div class="container mb-5" style="max-width: 1000px;">
    <?php if($pesan): ?>
        <div class="alert alert-<?= $tipe_pesan ?> py-3 rounded-4 border-0 d-flex align-items-center mb-4 fw-medium shadow-sm">
            <i class="bi <?= $tipe_pesan == 'success' ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' ?> fs-4 me-3"></i> 
            <?= $pesan ?>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            
            <div class="income-card mb-4">
                <p class="mb-1 text-white-50 fw-bold text-uppercase" style="font-size: 13px;">Total Saldo Aktif</p>
                <h2 class="fw-bold mb-0">Rp <?= number_format($myWallet['saldo'], 0, ',', '.') ?></h2>
            </div>

            <button class="btn btn-dark w-100 fw-bold rounded-pill py-3 mb-4 shadow-sm" data-bs-toggle="modal" data-bs-target="#topupPelangganModal">
                <i class="bi bi-phone-vibrate me-2"></i>Top Up Saldo Pelanggan
            </button>

            <div class="modern-card text-center">
                <h5 class="fw-bold mb-1"><?= htmlspecialchars($merchant_name) ?></h5>
                <div class="badge bg-light text-dark border rounded-pill px-3 py-2 mb-4 shadow-sm">
                    Kode Kasir: <span class="fw-bold text-success ms-1"><?= htmlspecialchars($merchant_code) ?></span>
                </div>
                
                <div class="qr-box mb-3">
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=<?= $merchant_code ?>&color=0f172a" alt="QR Merchant" class="img-fluid rounded-3">
                </div>
                <p class="text-muted small mb-0">Tampilkan QR ini ke pelanggan untuk menerima pembayaran.</p>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="modern-card h-100 p-0 overflow-hidden">
                <div class="p-4 border-bottom border-light">
                    <h5 class="fw-bold mb-0"><i class="bi bi-list-columns-reverse me-2 text-success"></i>Riwayat Transaksi Global</h5>
                </div>
                <div class="table-responsive p-3">
                    <table class="table table-custom mb-0">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Detail Transaksi</th>
                                <th>Nominal</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($history)): ?>
                                <tr><td colspan="4" class="text-center py-4 text-muted">Belum ada transaksi.</td></tr>
                            <?php else: ?>
                                <?php foreach($history as $h): 
                                    // Cek apakah merchant ini adalah penerima atau pengirim di transaksi ini
                                    $is_incoming = ($h['penerima_wallet_id'] == $my_wallet_id);
                                    
                                    // Tentukan data yang akan ditampilkan
                                    $nama_tampil = $is_incoming ? $h['pengirim_nama'] : $h['penerima_nama'];
                                    $sign = $is_incoming ? '+' : '-';
                                    $color = $is_incoming ? 'text-success' : 'text-danger';
                                    $tipe_teks = $is_incoming ? 'Terima Pembayaran' : 'Top Up Pelanggan';
                                    
                                    // Jika Admin yang isi saldo ke merchant
                                    if(empty($nama_tampil) && $is_incoming) {
                                        $nama_tampil = "ADMIN / SISTEM";
                                        $tipe_teks = "Top Up Dari Pusat";
                                    }
                                ?>
                                <tr>
                                    <td class="text-muted small">
                                        <?= date('d M, H:i', strtotime($h['created_at'])) ?>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($nama_tampil) ?></div>
                                        <div class="text-muted small fst-italic mb-1">"<?= htmlspecialchars($h['keterangan']) ?>"</div>
                                        <div class="badge <?= $is_incoming ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?> border" style="font-size:10px;">
                                            <?= $tipe_teks ?>
                                        </div>
                                    </td>
                                    <td class="fw-bold <?= $color ?>">
                                        <?= $sign ?> Rp <?= number_format($h['jumlah'], 0, ',', '.') ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-success rounded-pill"><i class="bi bi-check-circle me-1"></i>Selesai</span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="topupPelangganModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content p-4" style="border-radius: 28px; border: none;">
      <div class="modal-header border-0 pb-0 justify-content-center position-relative">
        <h5 class="fw-bold mb-0 text-center"><i class="bi bi-person-plus-fill text-success me-2"></i>Top Up Pelanggan</h5>
        <button type="button" class="btn-close position-absolute end-0 me-2" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body mt-3 pb-2">
        <form method="POST" autocomplete="off">
            <div class="mb-3">
                <label class="form-label small fw-bold text-muted ms-1">No. HP Pelanggan</label>
                <div class="input-group">
                    <input type="number" id="hp_pelanggan" name="hp_pelanggan" class="form-control custom-input border-end-0" placeholder="08xxxxxx" required onkeyup="checkRecipient(this.value)" autocomplete="off">
                    <button class="btn btn-outline-secondary border-start-0" type="button" style="border-radius: 0 16px 16px 0; border: 2px solid #f1f5f9; background: #f8fafc;" data-bs-dismiss="modal" data-bs-toggle="modal" data-bs-target="#scanQRModal">
                        <i class="bi bi-qr-code-scan text-success fs-5"></i>
                    </button>
                </div>
                <div id="nama_pelanggan" class="fw-bold mt-2 ms-1" style="font-size: 14px; min-height: 21px;"></div>
            </div>
            
            <div class="mb-3">
                <label class="form-label small fw-bold text-muted ms-1">Nominal Top Up (Rp)</label>
                <input type="number" id="input_jumlah" name="jumlah" class="form-control custom-input fs-5 fw-bold text-success text-center" placeholder="0" required min="10000">
                <div class="form-text small text-muted text-center mt-2">Saldo Kasir Anda akan dipotong sesuai nominal.</div>
            </div>
            
            <div class="mb-4">
                <label class="form-label small fw-bold text-muted ms-1">PIN Kasir (Anda)</label>
                <input type="password" name="pin" class="form-control custom-input text-center" required maxlength="6" style="letter-spacing: 8px; font-size: 20px;" autocomplete="new-password" inputmode="numeric">
            </div>
            
            <button type="submit" name="btn_topup_pelanggan" class="btn btn-success w-100 fw-bold rounded-pill py-3 shadow-sm">Kirim Saldo Sekarang</button>
        </form>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="scanQRModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content p-4" style="border-radius: 28px; border: none;">
      <div class="modal-header border-0 pb-0 justify-content-center position-relative">
        <h5 class="fw-bold mb-0 text-center text-success"><i class="bi bi-qr-code-scan me-2"></i>Scan QR Pelanggan</h5>
        <button type="button" class="btn-close position-absolute end-0 me-2" data-bs-dismiss="modal" onclick="kembaliKeTopUp()"></button>
      </div>
      <div class="modal-body text-center mt-2 pb-2">
        <div id="scanOptionsArea">
            <p class="text-muted small mb-4">Pindai QR Pelanggan untuk top up saldo mereka secara otomatis.</p>
            <button class="btn btn-outline-success rounded-pill px-4 py-3 fw-bold w-100 mb-3" onclick="startCameraScan()">
                <i class="bi bi-camera me-2 fs-5"></i>Gunakan Kamera
            </button>
            <label for="qr-upload" class="btn btn-success rounded-pill px-4 py-3 fw-bold w-100" style="cursor: pointer;">
                <i class="bi bi-image me-2 fs-5"></i>Upload Gambar Galeri
            </label>
            <input type="file" id="qr-upload" accept="image/*" class="d-none">
        </div>

        <div id="cameraArea" class="d-none">
            <div id="reader" style="border-radius: 20px; overflow: hidden; border: 3px solid #10b981; margin-bottom: 15px;"></div>
            <button class="btn btn-light text-danger fw-bold rounded-pill w-100 border" onclick="resetScanModal()">
                <i class="bi bi-x-circle me-1"></i> Batalkan Kamera
            </button>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // --- FITUR CEK NAMA PELANGGAN ---
    function checkRecipient(hp) {
        const display = document.getElementById('nama_pelanggan');
        if (hp.length > 0) {
            fetch('get_user.php?hp=' + hp)
                .then(response => response.json())
                .then(data => {
                    if (data.nama_lengkap && data.nama_lengkap !== 'Tidak ditemukan') {
                        display.innerHTML = "<i class='bi bi-person-check-fill me-1'></i> " + data.nama_lengkap;
                        display.style.color = '#10b981';
                    } else {
                        display.innerHTML = "Pengguna tidak terdaftar";
                        display.style.color = '#ef4444';
                    }
                }).catch(err => console.log(err));
        } else { display.innerHTML = ""; }
    }

    // --- LOGIKA QR SCANNER MERCHANT ---
    let html5QrcodeScanner = null;
    const scanModalEl = document.getElementById('scanQRModal');
    
    document.addEventListener("DOMContentLoaded", function() {
        html5QrcodeScanner = new Html5Qrcode("reader");
    });

    function resetScanModal() {
        document.getElementById('scanOptionsArea').classList.remove('d-none');
        document.getElementById('cameraArea').classList.add('d-none');
        if (html5QrcodeScanner && html5QrcodeScanner.isScanning) {
            html5QrcodeScanner.stop().catch(err => console.log(err));
        }
    }

    // Jika pengguna menutup modal scan tanpa memindai, kembalikan ke modal Top Up
    function kembaliKeTopUp() {
        resetScanModal();
        setTimeout(() => {
            const topupModal = new bootstrap.Modal(document.getElementById('topupPelangganModal'));
            topupModal.show();
        }, 300);
    }

    function startCameraScan() {
        document.getElementById('scanOptionsArea').classList.add('d-none');
        document.getElementById('cameraArea').classList.remove('d-none');

        const config = { fps: 10, qrbox: { width: 220, height: 220 }, aspectRatio: 1.0 };
        html5QrcodeScanner.start({ facingMode: "environment" }, config, 
            (decodedText) => {
                if(html5QrcodeScanner.isScanning) {
                    html5QrcodeScanner.stop().then(() => {
                        prosesBerhasilScan(decodedText);
                    }).catch(err => console.log(err));
                } else {
                    prosesBerhasilScan(decodedText);
                }
            },
            (errorMessage) => {}
        ).catch((err) => { 
            alert("Kamera tidak dapat diakses atau izin kamera ditolak.");
            resetScanModal();
        });
    }

    document.getElementById('qr-upload').addEventListener('change', function(e) {
        if (e.target.files.length == 0) return;
        const imageFile = e.target.files[0];

        html5QrcodeScanner.scanFile(imageFile, true)
            .then(decodedText => {
                prosesBerhasilScan(decodedText);
            })
            .catch(err => {
                alert("QR Code tidak terdeteksi pada gambar.");
            });
        e.target.value = ''; 
    });

    // Aksi saat QR berhasil dipindai
    function prosesBerhasilScan(decodedText) {
        // Tutup modal scan
        const scanModalInstance = bootstrap.Modal.getInstance(scanModalEl);
        if (scanModalInstance) {
            scanModalInstance.hide();
        }

        // Isi form HP pelanggan di modal Top Up
        document.getElementById('hp_pelanggan').value = decodedText;
        checkRecipient(decodedText);

        // Buka kembali modal Top Up
        setTimeout(() => {
            const topupModal = new bootstrap.Modal(document.getElementById('topupPelangganModal'));
            topupModal.show();
            
            // Otomatis fokus ke kolom nominal
            document.getElementById('topupPelangganModal').addEventListener('shown.bs.modal', function () {
                document.getElementById('input_jumlah').focus();
            }, { once: true });
            
        }, 500);
    }
</script>
</body>
</html>