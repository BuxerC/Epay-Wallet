<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

// Koneksi Database
$host = 'localhost'; $dbname = 'epay_db'; $username = 'root'; $password = '';
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { 
    echo json_encode(['status' => 'error', 'message' => 'Database error']);
    exit;
}

$my_id = $_SESSION['user_id'];
$jenis = $_GET['jenis'] ?? 'transfer';
$nama_layanan = '';

// Menentukan nama layanan untuk ditampilkan di notifikasi (Tanpa Prefix Huruf)
switch ($jenis) {
    case 'pulsa': $nama_layanan = 'Beli Pulsa'; break;
    case 'token': $nama_layanan = 'Token Listrik'; break;
    case 'game':  $nama_layanan = 'Top Up Game'; break;
    case 'merchant': $nama_layanan = 'Bayar Merchant'; break;
    case 'online': $nama_layanan = 'Belanja Online'; break;
    case 'supermarket': $nama_layanan = 'ePay Supermarket'; break;
    case 'withdrawal': $nama_layanan = 'Tarik Dana'; break;
    case 'transfer':
    default: $nama_layanan = 'Transfer Dana'; break;
}

// GENERATE OTP: Murni 6 Digit Angka
$kode_otp_final = (string) rand(100000, 999999);

// Simpan ke Sesi Dinamis (Berdasarkan Jenis Transaksi)
if (!isset($_SESSION['otp_dinamis'])) {
    $_SESSION['otp_dinamis'] = [];
}
$_SESSION['otp_dinamis'][$jenis] = $kode_otp_final;

// Simpan ke Database untuk Riwayat
$expires_at = date('Y-m-d H:i:s', strtotime('+5 minutes'));
$stmtSaveOtp = $pdo->prepare("INSERT INTO otp_verifications (user_id, kode_otp, expires_at) VALUES (?, ?, ?)");
$stmtSaveOtp->execute([$my_id, $kode_otp_final, $expires_at]);

// Kembalikan response JSON ke Frontend
echo json_encode([
    'status' => 'success',
    'otp' => $kode_otp_final,
    'layanan' => $nama_layanan
]);
?>