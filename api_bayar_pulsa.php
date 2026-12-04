<?php
// api_bayar_pulsa.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); // Izinkan akses dari aplikasi lain
header('Access-Control-Allow-Methods: POST');

$host = 'localhost'; $dbname = 'epay_db'; $username = 'root'; $password = '';
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { 
    echo json_encode(['status' => 'error', 'message' => 'Koneksi Database Gagal']);
    exit;
}

// Ambil data POST dari aplikasi Pulsa
$user_id = $_POST['user_id'] ?? null;
$nominal = $_POST['nominal'] ?? null;
$keterangan = $_POST['keterangan'] ?? 'Pembelian Pulsa';

if ($user_id && $nominal) {
    try {
        $pdo->beginTransaction();

        // 1. Cek Saldo ePay saat ini
        $stmtCek = $pdo->prepare("SELECT saldo FROM wallets WHERE user_id = ? FOR UPDATE");
        $stmtCek->execute([$user_id]);
        $wallet = $stmtCek->fetch();

        if ($wallet && $wallet['saldo'] >= $nominal) {
            // 2. Potong Saldo
            $stmtUpdate = $pdo->prepare("UPDATE wallets SET saldo = saldo - ? WHERE user_id = ?");
            $stmtUpdate->execute([$nominal, $user_id]);

            // 3. Catat di tabel transactions (menggunakan format referensi yang sama seperti di admin.php)
            $kode_ref = 'PLS-' . time();
            $stmtLog = $pdo->prepare("INSERT INTO transactions (kode_referensi, pengirim_wallet_id, jumlah, tipe_transaksi, status, keterangan) VALUES (?, (SELECT id FROM wallets WHERE user_id = ?), ?, 'beli_pulsa', 'berhasil', ?)");
            $stmtLog->execute([$kode_ref, $user_id, $nominal, $keterangan]);

            $pdo->commit();
            echo json_encode(['status' => 'success', 'message' => 'Pembayaran berhasil, saldo terpotong', 'sisa_saldo' => $wallet['saldo'] - $nominal]);
        } else {
            $pdo->rollBack();
            echo json_encode(['status' => 'failed', 'message' => 'Saldo ePay tidak mencukupi']);
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Data tidak lengkap']);
}
?>