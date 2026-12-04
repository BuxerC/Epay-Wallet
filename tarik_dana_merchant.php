<?php
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: login_merchant.php");
    exit;
}

$host = 'localhost'; $dbname = 'epay_db'; $username = 'root'; $password = '';
try {
    $koneksi = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $koneksi->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Koneksi Gagal: " . $e->getMessage());
}

$pesan = '';
$merchant_user = $_SESSION['user'];

// 1. Ambil Saldo Merchant Saat Ini
$stmt_saldo = $koneksi->prepare("SELECT saldo FROM akun_merchant WHERE user = ?");
$stmt_saldo->execute([$merchant_user]);
$merchant_data = $stmt_saldo->fetch(PDO::FETCH_ASSOC);
$saldo_merchant = $merchant_data['saldo'] ?? 0;

// 2. Proses Penarikan (Withdrawal)
if (isset($_POST['tarik_dana'])) {
    $no_hp_tujuan = htmlspecialchars($_POST['no_hp_tujuan']);
    $nominal_tarik = (int)$_POST['nominal_tarik'];

    if ($nominal_tarik < 10000) {
        $pesan = "Minimal penarikan adalah Rp 10.000";
    } elseif ($nominal_tarik > $saldo_merchant) {
        $pesan = "Saldo Merchant tidak mencukupi!";
    } else {
        try {
            $koneksi->beginTransaction();

            // Cari ID Wallet ePay tujuan berdasarkan No HP
            $stmt_cek = $koneksi->prepare("SELECT w.id FROM wallets w JOIN users u ON w.user_id = u.id WHERE u.no_hp = ?");
            $stmt_cek->execute([$no_hp_tujuan]);
            $wallet_tujuan = $stmt_cek->fetch(PDO::FETCH_ASSOC);

            if (!$wallet_tujuan) {
                throw new Exception("Nomor HP ePay tidak terdaftar.");
            }

            $wallet_id = $wallet_tujuan['id'];
            $kode_ref = 'WD-M-' . time();

            // Potong Saldo Merchant
            $stmt_potong = $koneksi->prepare("UPDATE akun_merchant SET saldo = saldo - ? WHERE user = ?");
            $stmt_potong->execute([$nominal_tarik, $merchant_user]);

            // Tambah Saldo ke ePay User
            $stmt_tambah = $koneksi->prepare("UPDATE wallets SET saldo = saldo + ? WHERE id = ?");
            $stmt_tambah->execute([$nominal_tarik, $wallet_id]);

            // Catat Log Transaksi
            $keterangan = "Penarikan Saldo Merchant " . $_SESSION['nama_merchant'];
            $stmt_log = $koneksi->prepare("INSERT INTO transactions (kode_referensi, pengirim_wallet_id, penerima_wallet_id, jumlah, tipe_transaksi, status, keterangan) VALUES (?, NULL, ?, ?, 'withdrawal', 'berhasil', ?)");
            $stmt_log->execute([$kode_ref, $wallet_id, $nominal_tarik, $keterangan]);

            $koneksi->commit();
            $pesan = "Penarikan berhasil diproses!";
            $saldo_merchant -= $nominal_tarik; // Update tampilan

        } catch (Exception $e) {
            $koneksi->rollBack();
            $pesan = "Gagal: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head><title>Tarik Dana Merchant</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="bg-light p-5">
    <div class="container" style="max-width: 500px;">
        <div class="card shadow">
            <div class="card-body">
                <h4 class="fw-bold">Tarik Saldo Merchant</h4>
                <p class="text-muted">Total Saldo: <strong>Rp <?= number_format($saldo_merchant, 0, ',', '.') ?></strong></p>
                
                <?php if ($pesan): ?>
                    <div class="alert alert-info"><?= $pesan ?></div>
                <?php endif; ?>

                <form method="POST">
                    <div class="mb-3">
                        <label>Nomor HP ePay Tujuan</label>
                        <input type="text" name="no_hp_tujuan" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>Nominal (Min. Rp 10.000)</label>
                        <input type="number" name="nominal_tarik" class="form-control" required>
                    </div>
                    <button type="submit" name="tarik_dana" class="btn btn-primary w-100">Cairkan ke ePay</button>
                    <a href="merchant_indomaret.php" class="btn btn-outline-secondary w-100 mt-2">Kembali ke Dashboard</a>
                </form>
            </div>
        </div>
    </div>
</body>
</html>