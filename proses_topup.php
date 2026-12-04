<?php
session_start();

$host = 'localhost';
$dbname = 'epay_db'; 
$username = 'root'; 
$password = '';     

try {
    $koneksi = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $koneksi->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1. Menangkap Data dari Form
    $no_hp = htmlspecialchars($_POST['no_hp'] ?? '');
    $nominal = filter_var($_POST['nominal'], FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
    $adm = filter_var($_POST['adm'], FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
    $namamerchant = htmlspecialchars($_POST['namamerchant'] ?? '');
    
    // Konfigurasi data transaksi
    $status = 'berhasil'; 
    $tipe_transaksi = 'topup';
    $kode_referensi = 'TU-' . time() . rand(100, 999); 

    // Validasi input kosong
    if (empty($no_hp) || empty($nominal)) {
        die("<script>alert('Data tidak lengkap!'); window.history.back();</script>");
    }

    $koneksi->beginTransaction();

    // 2. Cari ID Wallet berdasarkan no_hp
    $query_cek_wallet = "SELECT w.id 
                         FROM wallets w 
                         JOIN users u ON w.user_id = u.id 
                         WHERE u.no_hp = :no_hp";
                         
    $stmt_cek = $koneksi->prepare($query_cek_wallet);
    $stmt_cek->execute([':no_hp' => $no_hp]);
    
    $wallet = $stmt_cek->fetch(PDO::FETCH_ASSOC);
    
    // Jika wallet atau user tidak ditemukan
    if (!$wallet) {
        $koneksi->rollBack();
        die("<script>alert('Gagal: Pengguna ePay untuk nomor HP tersebut tidak ditemukan!'); window.history.back();</script>");
    }
    
    $penerima_wallet_id = $wallet['id'];

    // 3. Insert ke tabel transactions
    $query_insert = "INSERT INTO transactions 
                    (kode_referensi, pengirim_wallet_id, penerima_wallet_id, jumlah, tipe_transaksi, status, adm, namamerchant) 
                    VALUES 
                    (:kode_referensi, NULL, :penerima_wallet_id, :jumlah, :tipe_transaksi, :status, :adm, :namamerchant)";

    $stmt_insert = $koneksi->prepare($query_insert);
    $stmt_insert->execute([
        ':kode_referensi'     => $kode_referensi,
        ':penerima_wallet_id' => $penerima_wallet_id,
        ':jumlah'             => $nominal,
        ':tipe_transaksi'     => $tipe_transaksi,
        ':status'             => $status,
        ':adm'                => $adm,
        ':namamerchant'       => $namamerchant
    ]);

    // 4. Update Saldo Pelanggan di tabel wallets
    $query_update = "UPDATE wallets SET saldo = saldo + :nominal WHERE id = :wallet_id";
    $stmt_update = $koneksi->prepare($query_update);
    $stmt_update->execute([
        ':nominal'   => $nominal,
        ':wallet_id' => $penerima_wallet_id
    ]);

    // 5. Tambahkan Bonus Biaya Admin ke Saldo Merchant
    if (isset($_SESSION['user'])) {
        $merchant_user = $_SESSION['user'];
        $query_bonus = "UPDATE akun_merchant SET saldo = saldo + :adm WHERE user = :merchant_user";
        $stmt_bonus = $koneksi->prepare($query_bonus);
        $stmt_bonus->execute([
            ':adm' => $adm,
            ':merchant_user' => $merchant_user
        ]);
    } else {
        // Hentikan proses jika sesi merchant tidak ditemukan
        $koneksi->rollBack();
        die("<script>alert('Gagal: Sesi merchant Anda tidak valid. Silakan login ulang.'); window.location.href='login_merchant.php';</script>");
    }

    // Eksekusi semua kueri ke database
    $koneksi->commit();

    echo "<script>
            alert('Top-up berhasil! Saldo pelanggan dan komisi Anda telah ditambahkan.');
            window.location.href = 'merchant_indomaret.php';
          </script>";

} catch (Exception $e) { 
    // Menggunakan kelas Exception umum untuk menangkap PDOException maupun Exception bawaan
    if (isset($koneksi) && $koneksi->inTransaction()) {
        $koneksi->rollBack();
    }
    die("Terjadi Kesalahan Sistem: " . $e->getMessage());
}
?>