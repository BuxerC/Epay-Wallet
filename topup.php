<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }

$host = 'localhost'; $dbname = 'epay_db'; $username = 'root'; $password = ''; 
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { die("Koneksi Gagal: " . $e->getMessage()); }

$pesan = ''; $tipe_pesan = 'info';
$instruksi = null; // Menyimpan data instruksi setelah sukses submit

// ==========================================
// KONFIGURASI TOP UP (BIAYA & BANK)
// ==========================================
$biaya_admin = 2500; // Contoh Biaya Admin Rp 2.500

$daftar_bank = [
    'BCA' => ['rek' => '08127633350', 'nama' => 'PT ePay'],
    'Mandiri' => ['rek' => '081276333350', 'nama' => 'PT ePay'],
    'BRI' => ['rek' => '081276333350', 'nama' => 'PT ePay'],
    'BNI' => ['rek' => '081276333350', 'nama' => 'PT ePay']
];

if (isset($_POST['btn_topup'])) {
    $jumlah = $_POST['jumlah'];
    $bank_pilihan = $_POST['bank'];
    $my_id = $_SESSION['user_id'];

    if ($jumlah < 10000) {
        $pesan = "Minimal Top Up Rp 10.000";
        $tipe_pesan = 'danger';
    } elseif (!array_key_exists($bank_pilihan, $daftar_bank)) {
        $pesan = "Pilihan bank tidak valid.";
        $tipe_pesan = 'danger';
    } else {
        try {
            $stmtWallet = $pdo->prepare("SELECT id FROM wallets WHERE user_id = ?");
            $stmtWallet->execute([$my_id]);
            $wallet = $stmtWallet->fetch();

            if ($wallet) {
                $wallet_id = $wallet['id'];
                $kode_referensi = 'TU-' . time() . rand(100, 999);
                $total_bayar = $jumlah + $biaya_admin;
                
                // Simpan informasi Bank dan Total ke kolom keterangan
                $keterangan = "Via " . $bank_pilihan . " | Total Bayar: Rp " . number_format($total_bayar, 0, ',', '.');
                
                $stmt = $pdo->prepare("INSERT INTO transactions (kode_referensi, penerima_wallet_id, jumlah, tipe_transaksi, status, keterangan) VALUES (?, ?, ?, 'topup', 'pending', ?)");
                
                if ($stmt->execute([$kode_referensi, $wallet_id, $jumlah, $keterangan])) {
                    // Siapkan data instruksi untuk ditampilkan ke user
                    $instruksi = [
                        'bank' => $bank_pilihan,
                        'rek' => $daftar_bank[$bank_pilihan]['rek'],
                        'atas_nama' => $daftar_bank[$bank_pilihan]['nama'],
                        'jumlah_saldo' => $jumlah,
                        'biaya_admin' => $biaya_admin,
                        'total_bayar' => $total_bayar,
                        'kode' => $kode_referensi
                    ];
                }
            } else {
                throw new Exception("Dompet tidak ditemukan.");
            }
        } catch (Exception $e) {
            $pesan = "Gagal memproses Top Up: " . $e->getMessage();
            $tipe_pesan = 'danger';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <title>Top Up Saldo - ePay</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body { background: #f8fafc; font-family: 'Plus Jakarta Sans', sans-serif; color: #0f172a; }
        .card { border: none; border-radius: 24px; box-shadow: 0 10px 30px rgba(0,0,0,0.04); }
        .btn-primary-custom { background: linear-gradient(135deg, #4f46e5, #7c3aed); color: white; border: none; padding: 14px; border-radius: 16px; font-weight: bold; transition: all 0.3s; }
        .btn-primary-custom:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(79, 70, 229, 0.3); color: white;}
        .custom-input { border-radius: 16px; padding: 14px 18px; border: 2px solid #f1f5f9; background: #f8fafc; font-weight: 600; font-size: 16px; }
        .custom-input:focus { border-color: #4f46e5; background: #fff; box-shadow: none; outline: none; }
        .summary-box { background: #f8fafc; border-radius: 16px; padding: 16px; margin-top: 15px; border: 1px solid #e2e8f0; }
        .instruksi-box { border: 2px dashed #4f46e5; background: #eef2ff; border-radius: 20px; padding: 24px; }
    </style>
</head>
<body>
<div class="container mt-5 mb-5">
    <div class="row justify-content-center">
        <div class="col-md-5">
            
            <?php if(!$instruksi): ?>
            <!-- FORM TOP UP -->
            <div class="card p-4">
                <div class="d-flex align-items-center mb-4">
                    <a href="transfer.php" class="text-dark me-3 fs-5"><i class="bi bi-arrow-left"></i></a>
                    <h4 class="fw-bold mb-0">Top Up Saldo</h4>
                </div>
                
                <?php if($pesan): ?> 
                    <div class="alert alert-<?= $tipe_pesan ?> rounded-3"><i class="bi bi-info-circle-fill me-2"></i><?= $pesan ?></div> 
                <?php endif; ?>
                
                <form method="POST">
                    <div class="mb-3">
                        <label class="small fw-bold text-muted ms-1 mb-2">Nominal Saldo (Min. Rp 10.000)</label>
                        <input type="number" name="jumlah" id="nominal" class="form-control custom-input text-primary fs-4" placeholder="0" required min="10000" onkeyup="hitungTotal()">
                    </div>

                    <div class="mb-3">
                        <label class="small fw-bold text-muted ms-1 mb-2">Pilih Bank Tujuan Transfer</label>
                        <select name="bank" class="form-select custom-input" required>
                            <option value="" disabled selected>-- Pilih Bank --</option>
                            <?php foreach($daftar_bank as $kode => $bank): ?>
                                <option value="<?= $kode ?>">Bank <?= $kode ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="summary-box mb-4">
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted small">Saldo Didapat</span>
                            <span class="fw-bold" id="saldo_display">Rp 0</span>
                        </div>
                        <div class="d-flex justify-content-between mb-2 pb-2 border-bottom">
                            <span class="text-muted small">Biaya Admin</span>
                            <span class="fw-bold text-danger">+ Rp <?= number_format($biaya_admin, 0, ',', '.') ?></span>
                        </div>
                        <div class="d-flex justify-content-between pt-1">
                            <span class="fw-bold text-dark">Total Pembayaran</span>
                            <span class="fw-bold text-primary fs-5" id="total_display">Rp 0</span>
                        </div>
                    </div>
                    
                    <button type="submit" name="btn_topup" class="btn btn-primary-custom w-100 mb-2">Konfirmasi Top Up</button>
                </form>
            </div>

            <?php else: ?>
            <!-- HALAMAN INSTRUKSI TRANSFER -->
            <div class="card p-4 text-center">
                <div class="mb-3"><i class="bi bi-clock-history text-warning" style="font-size: 3rem;"></i></div>
                <h4 class="fw-bold">Menunggu Pembayaran</h4>
                <p class="text-muted small">Pesanan berhasil dibuat. Silakan selesaikan pembayaran Anda.</p>

                <div class="instruksi-box mt-3 mb-4 text-start">
                    <p class="small text-muted mb-1 fw-bold">Transfer ke Bank <?= $instruksi['bank'] ?></p>
                    <h3 class="fw-bold text-dark mb-0 font-monospace"><?= $instruksi['rek'] ?></h3>
                    <p class="small text-muted mt-1">A.N <?= $instruksi['atas_nama'] ?></p>

                    <div class="mt-4 pt-3 border-top border-primary border-opacity-25">
                        <p class="small text-muted mb-1 fw-bold">Total Pembayaran (Termasuk Admin)</p>
                        <h2 class="fw-bold text-primary mb-0">Rp <?= number_format($instruksi['total_bayar'], 0, ',', '.') ?></h2>
                    </div>
                </div>

                <div class="alert alert-light border text-start small mb-4">
                    <ul class="mb-0 ps-3 text-muted">
                        <li>Pastikan nominal transfer <b>sama persis</b> hingga digit terakhir.</li>
                        <li>Saldo sebesar <b>Rp <?= number_format($instruksi['jumlah_saldo'], 0, ',', '.') ?></b> akan masuk setelah admin memverifikasi.</li>
                        <li>Kode Ref: <?= $instruksi['kode'] ?></li>
                    </ul>
                </div>

                <a href="transfer.php" class="btn btn-primary-custom w-100">Saya Sudah Transfer</a>
            </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<script>
    // JS Untuk Update Total Bayar Secara Real-Time
    function hitungTotal() {
        let nominalInput = document.getElementById('nominal').value;
        let admin = <?= $biaya_admin ?>;
        
        if (nominalInput && parseInt(nominalInput) > 0) {
            let nominal = parseInt(nominalInput);
            let total = nominal + admin;
            
            document.getElementById('saldo_display').innerText = "Rp " + nominal.toLocaleString('id-ID');
            document.getElementById('total_display').innerText = "Rp " + total.toLocaleString('id-ID');
        } else {
            document.getElementById('saldo_display').innerText = "Rp 0";
            document.getElementById('total_display').innerText = "Rp 0";
        }
    }
</script>
</body>
</html>