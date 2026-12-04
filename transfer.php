<?php
session_start();

// Proteksi Halaman
if (!isset($_SESSION['user_id'])) { 
    header("Location: login.php"); 
    exit(); 
}

// ==========================================
// GENERATE TOKEN TRANSAKSI (ANTI-CSRF)
// ==========================================
if (empty($_SESSION['trx_token'])) {
    // Membuat token acak 32 byte yang dikonversi ke Hex
    $_SESSION['trx_token'] = bin2hex(random_bytes(32));
}
$trx_token = $_SESSION['trx_token'];

// Koneksi Database
$host = 'localhost'; $dbname = 'epay_db'; $username = 'root'; $password = ''; 
$pesan = ''; $tipe_pesan = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { 
    die("Koneksi Gagal: " . $e->getMessage()); 
}

$my_id = $_SESSION['user_id']; 
$my_name = $_SESSION['nama_lengkap'];

// ==========================================
// 1. PROSES TRANSFER DANA (VIA NOMOR HP)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_transfer'])) {
    $penerima_hp = trim($_POST['penerima_hp']);
    $jumlah = $_POST['jumlah'];
    $pin_input = $_POST['pin']; 
    $otp_input = $_POST['otp'];
    $keterangan = $_POST['keterangan'];
    $kode_referensi = 'EPAY-' . rand(1000, 9999) . time();

    // Tentukan Saldo Mengendap (Minimal tersisa Rp 10.000 di akun)
    $saldo_mengendap = 10000; 

    try {
        // 1. VALIDASI TOKEN TRANSAKSI
        if (!isset($_SESSION['trx_token']) || empty($_POST['trx_token']) || $_POST['trx_token'] !== $_SESSION['trx_token']) {
            throw new Exception("Token transaksi tidak valid atau sudah kadaluarsa. Silakan muat ulang halaman.");
        }

        // 2. VALIDASI PIN
        $stmtCekPin = $pdo->prepare("SELECT pin FROM users WHERE id = ?");
        $stmtCekPin->execute([$my_id]); 
        $user_data = $stmtCekPin->fetch();

        if (!password_verify($pin_input, $user_data['pin'])) {
            throw new Exception("PIN keamanan salah. Transaksi dibatalkan.");
        }

        // 3. VALIDASI OTP DINAMIS (Khusus Transfer)
        if (!isset($_SESSION['otp_dinamis']['transfer']) || $otp_input !== $_SESSION['otp_dinamis']['transfer']) {
            throw new Exception("Kode OTP Transfer salah atau sudah kadaluarsa.");
        }

        $pdo->beginTransaction();

        $stmtMyWallet = $pdo->prepare("SELECT id, saldo FROM wallets WHERE user_id = ? FOR UPDATE");
        $stmtMyWallet->execute([$my_id]); 
        $myWallet = $stmtMyWallet->fetch();

        // 4. VALIDASI PEMBATASAN SALDO MINIMUM
        if (($myWallet['saldo'] - $jumlah) < $saldo_mengendap) {
            throw new Exception("Saldo tidak mencukupi. Harus tersisa minimal Rp " . number_format($saldo_mengendap, 0, ',', '.') . " di dompet Anda.");
        }

        $stmtCekPenerima = $pdo->prepare("SELECT id FROM users WHERE no_hp = ?");
        $stmtCekPenerima->execute([$penerima_hp]);
        $targetUser = $stmtCekPenerima->fetch();

        if (!$targetUser) throw new Exception("Nomor HP Penerima tidak ditemukan/terdaftar.");
        $penerima_id = $targetUser['id'];

        if ($my_id == $penerima_id) throw new Exception("Tidak bisa mentransfer ke akun sendiri.");

        $stmtTarget = $pdo->prepare("SELECT id FROM wallets WHERE user_id = ? FOR UPDATE");
        $stmtTarget->execute([$penerima_id]); 
        $targetWallet = $stmtTarget->fetch();

        if (!$targetWallet) throw new Exception("Dompet Penerima tidak ditemukan.");

        // Catat Transaksi
        $stmtLog = $pdo->prepare("INSERT INTO transactions (kode_referensi, pengirim_wallet_id, penerima_wallet_id, jumlah, tipe_transaksi, status, keterangan) VALUES (?, ?, ?, ?, 'transfer', 'berhasil', ?)");
        $stmtLog->execute([$kode_referensi, $myWallet['id'], $targetWallet['id'], $jumlah, $keterangan]);

        $pdo->commit(); 
        
        // 5. RESET TOKEN & OTP SETELAH SUKSES (Pencegahan Double-Submit & Reuse OTP)
        $_SESSION['trx_token'] = bin2hex(random_bytes(32));
        unset($_SESSION['otp_dinamis']);

        header("Location: transfer.php?status=success"); 
        exit();

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pesan = $e->getMessage(); 
        $tipe_pesan = "danger";
    }
}

// ==========================================
// 1.2 PROSES PEMBELIAN PULSA & TOKEN
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && (isset($_POST['btn_pulsa']) || isset($_POST['btn_token']))) {
    $jenis = isset($_POST['btn_pulsa']) ? 'Pulsa' : 'Token Listrik';
    $nomor_tujuan = trim($_POST['nomor_tujuan']);
    $jumlah = $_POST['jumlah'];
    $pin_input = $_POST['pin'];
    $otp_input = $_POST['otp'];
    $keterangan = "Pembelian $jenis - $nomor_tujuan";
    $kode_referensi = 'EPAY-' . rand(1000, 9999) . time();

    try {
        $kunci_otp = isset($_POST['btn_pulsa']) ? 'pulsa' : 'token';

        // Validasi Token
        if (!isset($_SESSION['trx_token']) || empty($_POST['trx_token']) || $_POST['trx_token'] !== $_SESSION['trx_token']) {
            throw new Exception("Token transaksi tidak valid. Silakan muat ulang halaman.");
        }

        // Validasi PIN
        $stmtCekPin = $pdo->prepare("SELECT pin FROM users WHERE id = ?");
        $stmtCekPin->execute([$my_id]); 
        $user_data = $stmtCekPin->fetch();

        if (!password_verify($pin_input, $user_data['pin'])) {
            throw new Exception("PIN keamanan salah. Transaksi dibatalkan.");
        }

        // Validasi OTP Dinamis
        if (!isset($_SESSION['otp_dinamis'][$kunci_otp]) || $otp_input !== $_SESSION['otp_dinamis'][$kunci_otp]) {
            throw new Exception("Kode OTP $jenis salah atau sudah kadaluarsa.");
        }

        $pdo->beginTransaction();

        $stmtMyWallet = $pdo->prepare("SELECT id, saldo FROM wallets WHERE user_id = ? FOR UPDATE");
        $stmtMyWallet->execute([$my_id]); 
        $myWallet = $stmtMyWallet->fetch();

        if ($myWallet['saldo'] < $jumlah) throw new Exception("Saldo Anda tidak mencukupi untuk membeli $jenis.");

        $penerima_sistem = $myWallet['id']; 

        $stmtLog = $pdo->prepare("INSERT INTO transactions (kode_referensi, pengirim_wallet_id, penerima_wallet_id, jumlah, tipe_transaksi, status, keterangan) VALUES (?, ?, ?, ?, 'transfer', 'berhasil', ?)");
        $stmtLog->execute([$kode_referensi, $myWallet['id'], $penerima_sistem, $jumlah, $keterangan]);

        $pdo->commit(); 

        // Reset
        $_SESSION['trx_token'] = bin2hex(random_bytes(32));
        unset($_SESSION['otp_dinamis']);

        header("Location: transfer.php?status=success_buy&jenis=" . urlencode($jenis)); 
        exit();

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pesan = $e->getMessage(); 
        $tipe_pesan = "danger";
    }
}

// ==========================================
// 1.3 PROSES PEMBELIAN VOUCHER GAME
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_game'])) {
    $jenis = 'Voucher Game';
    $game_pilihan = trim($_POST['game_pilihan']);
    $player_id = trim($_POST['player_id']);
    $jumlah = $_POST['jumlah'];
    $pin_input = $_POST['pin'];
    $otp_input = $_POST['otp'];
    $keterangan = "Pembelian $jenis ($game_pilihan) - ID: $player_id";
    $kode_referensi = 'EPAY-' . rand(1000, 9999) . time();

    try {
        // Validasi Token
        if (!isset($_SESSION['trx_token']) || empty($_POST['trx_token']) || $_POST['trx_token'] !== $_SESSION['trx_token']) {
            throw new Exception("Token transaksi tidak valid. Silakan muat ulang halaman.");
        }

        // Validasi PIN
        $stmtCekPin = $pdo->prepare("SELECT pin FROM users WHERE id = ?");
        $stmtCekPin->execute([$my_id]); 
        $user_data = $stmtCekPin->fetch();

        if (!password_verify($pin_input, $user_data['pin'])) {
            throw new Exception("PIN keamanan salah. Transaksi dibatalkan.");
        }

        // Validasi OTP Dinamis
        if (!isset($_SESSION['otp_dinamis']['game']) || $otp_input !== $_SESSION['otp_dinamis']['game']) {
            throw new Exception("Kode OTP Top Up Game salah atau sudah kadaluarsa.");
        }

        $pdo->beginTransaction();

        $stmtMyWallet = $pdo->prepare("SELECT id, saldo FROM wallets WHERE user_id = ? FOR UPDATE");
        $stmtMyWallet->execute([$my_id]); 
        $myWallet = $stmtMyWallet->fetch();

        if ($myWallet['saldo'] < $jumlah) throw new Exception("Saldo Anda tidak mencukupi untuk membeli $jenis.");

        $penerima_sistem = $myWallet['id']; 

        $stmtLog = $pdo->prepare("INSERT INTO transactions (kode_referensi, pengirim_wallet_id, penerima_wallet_id, jumlah, tipe_transaksi, status, keterangan) VALUES (?, ?, ?, ?, 'transfer', 'berhasil', ?)");
        $stmtLog->execute([$kode_referensi, $myWallet['id'], $penerima_sistem, $jumlah, $keterangan]);

        $pdo->commit(); 

        // Reset
        $_SESSION['trx_token'] = bin2hex(random_bytes(32));
        unset($_SESSION['otp_dinamis']);

        header("Location: transfer.php?status=success_buy&jenis=" . urlencode($jenis)); 
        exit();

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pesan = $e->getMessage(); 
        $tipe_pesan = "danger";
    }
}

// ==========================================
// 1.4 PROSES PEMBAYARAN MERCHANT
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_merchant'])) {
    $nama_merchant = trim($_POST['nama_merchant']);
    $kode_struk = trim($_POST['kode_struk']);
    $jumlah = $_POST['jumlah'];
    $pin_input = $_POST['pin'];
    $otp_input = $_POST['otp'];
    $keterangan = "Pembayaran Merchant ($nama_merchant)" . ($kode_struk ? " - Catatan: $kode_struk" : "");
    $kode_referensi = 'EPAY-M-' . rand(1000, 9999) . time();

    try {
        // Validasi Token
        if (!isset($_SESSION['trx_token']) || empty($_POST['trx_token']) || $_POST['trx_token'] !== $_SESSION['trx_token']) {
            throw new Exception("Token transaksi tidak valid.");
        }

        // Validasi PIN
        $stmtCekPin = $pdo->prepare("SELECT pin FROM users WHERE id = ?");
        $stmtCekPin->execute([$my_id]); 
        $user_data = $stmtCekPin->fetch();

        if (!password_verify($pin_input, $user_data['pin'])) {
            throw new Exception("PIN keamanan salah.");
        }

        // Validasi OTP Dinamis
        if (!isset($_SESSION['otp_dinamis']['merchant']) || $otp_input !== $_SESSION['otp_dinamis']['merchant']) {
            throw new Exception("Kode OTP Pembayaran Merchant salah atau kadaluarsa.");
        }

        $pdo->beginTransaction();

        $stmtMyWallet = $pdo->prepare("SELECT id, saldo FROM wallets WHERE user_id = ? FOR UPDATE");
        $stmtMyWallet->execute([$my_id]); 
        $myWallet = $stmtMyWallet->fetch();

        if ($myWallet['saldo'] < $jumlah) throw new Exception("Saldo Anda tidak mencukupi untuk membayar ke merchant.");

        $penerima_sistem = $myWallet['id']; 

        $stmtLog = $pdo->prepare("INSERT INTO transactions (kode_referensi, pengirim_wallet_id, penerima_wallet_id, jumlah, tipe_transaksi, status, keterangan) VALUES (?, ?, ?, ?, 'transfer', 'berhasil', ?)");
        $stmtLog->execute([$kode_referensi, $myWallet['id'], $penerima_sistem, $jumlah, $keterangan]);

        $pdo->commit(); 

        // Reset
        $_SESSION['trx_token'] = bin2hex(random_bytes(32));
        unset($_SESSION['otp_dinamis']);

        header("Location: transfer.php?status=success_merchant&nama=" . urlencode($nama_merchant)); 
        exit();

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pesan = $e->getMessage(); 
        $tipe_pesan = "danger";
    }
}

// ==========================================
// 1.5 PROSES BELANJA ONLINE (E-COMMERCE)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_online'])) {
    $platform = trim($_POST['platform_belanja']);
    $kode_pembayaran = trim($_POST['kode_pembayaran']);
    $jumlah = $_POST['jumlah'];
    $pin_input = $_POST['pin'];
    $otp_input = $_POST['otp'];
    $keterangan = "Belanja Online ($platform) - VA/Kode: $kode_pembayaran";
    $kode_referensi = 'EPAY-O-' . rand(1000, 9999) . time();

    try {
        // Validasi Token
        if (!isset($_SESSION['trx_token']) || empty($_POST['trx_token']) || $_POST['trx_token'] !== $_SESSION['trx_token']) {
            throw new Exception("Token transaksi tidak valid.");
        }

        // Validasi PIN
        $stmtCekPin = $pdo->prepare("SELECT pin FROM users WHERE id = ?");
        $stmtCekPin->execute([$my_id]); 
        $user_data = $stmtCekPin->fetch();

        if (!password_verify($pin_input, $user_data['pin'])) {
            throw new Exception("PIN keamanan salah.");
        }

        // Validasi OTP Dinamis
        if (!isset($_SESSION['otp_dinamis']['online']) || $otp_input !== $_SESSION['otp_dinamis']['online']) {
            throw new Exception("Kode OTP Belanja Online salah atau kadaluarsa.");
        }

        $pdo->beginTransaction();

        $stmtMyWallet = $pdo->prepare("SELECT id, saldo FROM wallets WHERE user_id = ? FOR UPDATE");
        $stmtMyWallet->execute([$my_id]); 
        $myWallet = $stmtMyWallet->fetch();

        if ($myWallet['saldo'] < $jumlah) throw new Exception("Saldo Anda tidak mencukupi untuk membayar tagihan ini.");

        $penerima_sistem = $myWallet['id']; 

        $stmtLog = $pdo->prepare("INSERT INTO transactions (kode_referensi, pengirim_wallet_id, penerima_wallet_id, jumlah, tipe_transaksi, status, keterangan) VALUES (?, ?, ?, ?, 'transfer', 'berhasil', ?)");
        $stmtLog->execute([$kode_referensi, $myWallet['id'], $penerima_sistem, $jumlah, $keterangan]);

        $pdo->commit(); 

        // Reset
        $_SESSION['trx_token'] = bin2hex(random_bytes(32));
        unset($_SESSION['otp_dinamis']);

        header("Location: transfer.php?status=success_online&platform=" . urlencode($platform)); 
        exit();

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pesan = $e->getMessage(); 
        $tipe_pesan = "danger";
    }
}

// ==========================================
// 1.6 PROSES BELANJA SUPERMARKET (GROCERIES)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_supermarket'])) {
    $keranjang = trim($_POST['keranjang_belanja']); // Data item yang dibeli
    $jumlah = $_POST['jumlah_supermarket']; // Total Harga
    $pin_input = $_POST['pin'];
    $otp_input = $_POST['otp'];
    
    // Jika user submit kosong
    if($jumlah <= 0 || empty($keranjang)) {
        $pesan = "Keranjang belanja kosong. Silakan pilih barang terlebih dahulu."; 
        $tipe_pesan = "danger";
    } else {
        $keterangan = "Supermarket ePay: " . substr($keranjang, 0, 150) . (strlen($keranjang) > 150 ? '...' : ''); 
        $kode_referensi = 'EPAY-S-' . rand(1000, 9999) . time();

        try {
            // Validasi Token
            if (!isset($_SESSION['trx_token']) || empty($_POST['trx_token']) || $_POST['trx_token'] !== $_SESSION['trx_token']) {
                throw new Exception("Token transaksi tidak valid.");
            }

            // Validasi PIN
            $stmtCekPin = $pdo->prepare("SELECT pin FROM users WHERE id = ?");
            $stmtCekPin->execute([$my_id]); 
            $user_data = $stmtCekPin->fetch();

            if (!password_verify($pin_input, $user_data['pin'])) {
                throw new Exception("PIN keamanan salah.");
            }

            // Validasi OTP Dinamis
            if (!isset($_SESSION['otp_dinamis']['supermarket']) || $otp_input !== $_SESSION['otp_dinamis']['supermarket']) {
                throw new Exception("Kode OTP ePay Supermarket salah atau kadaluarsa.");
            }
            
            $pdo->beginTransaction();

            $stmtMyWallet = $pdo->prepare("SELECT id, saldo FROM wallets WHERE user_id = ? FOR UPDATE");
            $stmtMyWallet->execute([$my_id]); 
            $myWallet = $stmtMyWallet->fetch();

            if ($myWallet['saldo'] < $jumlah) throw new Exception("Saldo Anda tidak mencukupi untuk belanja ini.");

            $penerima_sistem = $myWallet['id']; 

            $stmtLog = $pdo->prepare("INSERT INTO transactions (kode_referensi, pengirim_wallet_id, penerima_wallet_id, jumlah, tipe_transaksi, status, keterangan) VALUES (?, ?, ?, ?, 'transfer', 'berhasil', ?)");
            $stmtLog->execute([$kode_referensi, $myWallet['id'], $penerima_sistem, $jumlah, $keterangan]);

            $pdo->commit(); 

            // Reset
            $_SESSION['trx_token'] = bin2hex(random_bytes(32));
            unset($_SESSION['otp_dinamis']);

            header("Location: transfer.php?status=success_supermarket"); 
            exit();

        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $pesan = $e->getMessage(); 
            $tipe_pesan = "danger";
        }
    }
}

// Handler Notifikasi
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'success') { 
        $pesan = "Transfer Berhasil Dikirim!"; 
        $tipe_pesan = "success"; 
    } elseif ($_GET['status'] == 'success_buy') {
        $pesan = "Pembelian " . htmlspecialchars($_GET['jenis']) . " Berhasil!"; 
        $tipe_pesan = "success"; 
    } elseif ($_GET['status'] == 'success_merchant') {
        $pesan = "Pembayaran di Merchant " . htmlspecialchars($_GET['nama']) . " Berhasil!"; 
        $tipe_pesan = "success"; 
    } elseif ($_GET['status'] == 'success_online') {
        $pesan = "Pembayaran Tagihan " . htmlspecialchars($_GET['platform']) . " Berhasil!"; 
        $tipe_pesan = "success"; 
    } elseif ($_GET['status'] == 'success_supermarket') {
        $pesan = "Pembayaran Belanja Supermarket Berhasil! Pesanan sedang disiapkan."; 
        $tipe_pesan = "success"; 
    }
}

// ==========================================
// 2. AMBIL DATA & KALKULASI SALDO DINAMIS
// ==========================================

$stmtHp = $pdo->prepare("SELECT no_hp FROM users WHERE id = ?");
$stmtHp->execute([$my_id]);
$my_hp = $stmtHp->fetchColumn();

$stmtWalletId = $pdo->prepare("SELECT id FROM wallets WHERE user_id = ?");
$stmtWalletId->execute([$my_id]);
$my_wallet_id = $stmtWalletId->fetchColumn();

$idmember = $my_hp;

// DANA MASUK
$sqlMasuk = "SELECT SUM(t.jumlah) AS jumlahmasuk
             FROM transactions t
             JOIN wallets w ON t.penerima_wallet_id = w.id
             JOIN users u ON w.user_id = u.id
             WHERE u.no_hp = ? 
             AND t.status = 'berhasil' 
             AND (t.pengirim_wallet_id != t.penerima_wallet_id OR t.pengirim_wallet_id IS NULL)";
$stmtMasuk = $pdo->prepare($sqlMasuk);
$stmtMasuk->execute([$idmember]);
$rowMasuk = $stmtMasuk->fetch(PDO::FETCH_ASSOC);
$tdanamasuk = $rowMasuk['jumlahmasuk'] ?: 0;

// DANA KELUAR
$sqlKeluar = "SELECT SUM(t.jumlah) AS jumlahkeluar
              FROM transactions t
              JOIN wallets w ON t.pengirim_wallet_id = w.id
              JOIN users u ON w.user_id = u.id
              WHERE u.no_hp = ? AND t.status = 'berhasil'";
$stmtKeluar = $pdo->prepare($sqlKeluar);
$stmtKeluar->execute([$idmember]);
$rowKeluar = $stmtKeluar->fetch(PDO::FETCH_ASSOC);
$tdanakeluar = $rowKeluar['jumlahkeluar'] ?: 0;

// Menghitung Saldo Bersih yang 100% Tepat
$sisasaldo = $tdanamasuk - $tdanakeluar;
$pdo->prepare("UPDATE wallets SET saldo = ? WHERE id = ?")->execute([$sisasaldo, $my_wallet_id]);
$current_balance = $sisasaldo;

// Ambil Riwayat Transaksi
$queryHistory = "SELECT t.kode_referensi, t.jumlah, t.keterangan, t.created_at, t.status, t.tipe_transaksi, up.nama_lengkap AS pengirim, un.nama_lengkap AS penerima, t.pengirim_wallet_id, t.penerima_wallet_id FROM transactions t LEFT JOIN wallets wp ON t.pengirim_wallet_id = wp.id LEFT JOIN users up ON wp.user_id = up.id LEFT JOIN wallets wn ON t.penerima_wallet_id = wn.id LEFT JOIN users un ON wn.user_id = un.id WHERE wp.user_id = $my_id OR wn.user_id = $my_id ORDER BY t.created_at DESC LIMIT 5";
$history = $pdo->query($queryHistory)->fetchAll(PDO::FETCH_ASSOC);

$queryFullHistory = "SELECT t.kode_referensi, t.jumlah, t.keterangan, t.created_at, t.status, t.tipe_transaksi, up.nama_lengkap AS pengirim, un.nama_lengkap AS penerima, t.pengirim_wallet_id, t.penerima_wallet_id FROM transactions t LEFT JOIN wallets wp ON t.pengirim_wallet_id = wp.id LEFT JOIN users up ON wp.user_id = up.id LEFT JOIN wallets wn ON t.penerima_wallet_id = wn.id LEFT JOIN users un ON wn.user_id = un.id WHERE wp.user_id = $my_id OR wn.user_id = $my_id ORDER BY t.created_at DESC LIMIT 50";
$full_history = $pdo->query($queryFullHistory)->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// GRAFIK DATA
// ==========================================
$current_day_of_week = date('w'); 
$start_of_week = date('Y-m-d', strtotime("-$current_day_of_week days")); 

$queryChart = "
    SELECT 
        DATE(t.created_at) as tgl,
        SUM(CASE WHEN (t.penerima_wallet_id = ? AND (t.pengirim_wallet_id != ? OR t.pengirim_wallet_id IS NULL)) THEN t.jumlah ELSE 0 END) as pemasukan,
        SUM(CASE WHEN t.pengirim_wallet_id = ? THEN t.jumlah ELSE 0 END) as pengeluaran
    FROM transactions t
    WHERE (t.pengirim_wallet_id = ? OR t.penerima_wallet_id = ?)
    AND t.status = 'berhasil'
    AND DATE(t.created_at) >= ?
    GROUP BY DATE(t.created_at)
";
$stmtChart = $pdo->prepare($queryChart);
$stmtChart->execute([$my_wallet_id, $my_wallet_id, $my_wallet_id, $my_wallet_id, $my_wallet_id, $start_of_week]);
$chartData = $stmtChart->fetchAll(PDO::FETCH_ASSOC);

$days_indonesia = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$chart_dates = [];
$chart_incomes = [0, 0, 0, 0, 0, 0, 0];
$chart_expenses = [0, 0, 0, 0, 0, 0, 0];

for ($i = 0; $i < 7; $i++) {
    $chart_dates[] = $days_indonesia[$i];
    $target_date = date('Y-m-d', strtotime($start_of_week . " +$i days"));
    
    foreach($chartData as $row) {
        if ($row['tgl'] == $target_date) {
            $chart_incomes[$i] = (int)$row['pemasukan'];
            $chart_expenses[$i] = (int)$row['pengeluaran'];
        }
    }
}

// Ambil Riwayat Pengguna untuk Kirim Lagi
$queryRecent = "SELECT DISTINCT u.no_hp, u.nama_lengkap FROM transactions t JOIN wallets w ON t.penerima_wallet_id = w.id JOIN users u ON w.user_id = u.id WHERE t.pengirim_wallet_id = (SELECT id FROM wallets WHERE user_id = $my_id) AND t.pengirim_wallet_id != t.penerima_wallet_id LIMIT 5";
$recent_users = $pdo->query($queryRecent)->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - ePay</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://unpkg.com/html5-qrcode"></script>

    <style>
        :root { --bg-color: #f4f7f6; --primary: #4f46e5; --success: #10b981; --danger: #ef4444; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--bg-color); color: #0f172a; }
        
        .navbar { background: #fff !important; box-shadow: 0 2px 15px rgba(0,0,0,0.03); padding: 15px 0; }
        .navbar-brand { font-weight: 800; font-size: 24px; color: var(--primary) !important; letter-spacing: -1px; }
        
        .wallet-card { background: linear-gradient(135deg, #312e81 0%, var(--primary) 100%); color: white; border-radius: 24px; position: relative; overflow: hidden; padding: 28px; border: none; box-shadow: 0 15px 35px rgba(79, 70, 229, 0.2); }
        .wallet-card::before { content: ""; position: absolute; width: 250px; height: 250px; background: rgba(255,255,255,0.05); border-radius: 50%; top: -80px; right: -80px; }
        .balance-title { font-size: 14px; opacity: 0.8; font-weight: 500; text-transform: uppercase; letter-spacing: 1px; }
        .balance-amount { font-size: 38px; font-weight: 800; letter-spacing: -1px; margin: 5px 0 15px 0; }
        
        .action-btn { cursor: pointer; transition: all 0.2s; z-index: 10; position: relative; display: block; }
        .action-btn:hover { transform: translateY(-3px); }
        .action-icon { width: 48px; height: 48px; background: rgba(255,255,255,0.2); backdrop-filter: blur(5px); border-radius: 16px; display: flex; align-items: center; justify-content: center; font-size: 22px; margin: 0 auto 8px; color: #fff; border: 1px solid rgba(255,255,255,0.1); }
        .action-text { font-size: 12px; font-weight: 600; opacity: 0.9; }

        .quick-user { cursor: pointer; transition: all 0.2s; border: 2px solid transparent; border-radius: 16px; padding: 12px 8px; text-align: center; min-width: 80px; background: #fff; box-shadow: 0 4px 10px rgba(0,0,0,0.02); }
        .quick-user:hover { border-color: var(--primary); background: #eef2ff; transform: translateY(-2px); }
        .avatar-circle { width: 45px; height: 45px; background: var(--primary); color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 8px; font-weight: bold; font-size: 16px; }
        
        .form-card { background: #fff; border-radius: 24px; border: none; padding: 24px; box-shadow: 0 10px 30px rgba(0,0,0,0.03); scroll-margin-top: 100px; }
        .custom-input { border-radius: 16px; padding: 14px 18px; border: 2px solid #f1f5f9; background: #f8fafc; font-weight: 500; transition: all 0.3s; }
        .custom-input:focus { border-color: var(--primary); background: #fff; box-shadow: none; outline: none; }
        .btn-action { background: var(--primary); color: white; border-radius: 16px; padding: 16px; font-weight: 700; border: none; transition: all 0.3s; box-shadow: 0 8px 20px rgba(79, 70, 229, 0.25); }
        .btn-action:hover { transform: translateY(-2px); box-shadow: 0 12px 25px rgba(79, 70, 229, 0.35); color: white; }
        .name-display { font-size: 13px; font-weight: 700; color: var(--primary); margin-top: 6px; min-height: 20px; padding-left: 5px; }

        .receipt-card { background: #fff; border-radius: 24px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.04); padding: 24px; margin-bottom: 20px; transition: transform 0.3s ease; }
        .receipt-card:hover { transform: translateY(-3px); }
        
        .status-badge { padding: 6px 14px; border-radius: 100px; font-weight: 700; font-size: 12px; display: inline-flex; align-items: center; }
        .badge-success { background: #ecfdf5; color: var(--success); }
        .badge-pending { background: #fffbeb; color: #d97706; }
        .badge-danger-custom { background: #fef2f2; color: #ef4444; }
        
        .amount-display { font-size: 28px; font-weight: 800; letter-spacing: -1px; margin: 15px 0; }
        .dashed-line { border-top: 2px dashed #e2e8f0; margin: 24px 0; position: relative; }
        .dashed-line::before, .dashed-line::after { content: ""; position: absolute; width: 30px; height: 30px; background: var(--bg-color); border-radius: 50%; top: -16px; z-index: 1; }
        .dashed-line::before { left: -40px; }
        .dashed-line::after { right: -40px; }
        .detail-row { display: flex; justify-content: space-between; margin-bottom: 12px; align-items: center; }
        .detail-label { color: #64748b; font-size: 14px; font-weight: 500; }
        .detail-value { color: #0f172a; font-size: 14px; font-weight: 700; text-align: right; }

        .hide-scrollbar::-webkit-scrollbar { display: none; }
        .hide-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        
        .modal-content { border-radius: 24px; border: none; }
        #reader { width: 100%; border-radius: 16px; overflow: hidden; border: 2px solid #4f46e5; }
        
        .history-scroll { max-height: 650px; overflow-y: auto; padding-right: 5px; }
        .nav-pills .nav-link { color: #64748b; transition: all 0.3s; }
        .nav-pills .nav-link.active { background-color: var(--primary); box-shadow: 0 4px 10px rgba(79, 70, 229, 0.2); }

        /* Supermarket Styles */
        .product-card { border: 1px solid #f1f5f9; border-radius: 16px; padding: 12px; text-align: center; cursor: pointer; transition: all 0.2s; background: #fff; height: 100%; }
        .product-card:hover { border-color: #10b981; box-shadow: 0 5px 15px rgba(16, 185, 129, 0.1); transform: translateY(-3px); }
        .product-icon { width: 50px; height: 50px; background: #ecfdf5; color: #10b981; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 24px; margin: 0 auto 10px; }
        .cart-item { display: flex; justify-content: space-between; align-items: center; padding: 10px; background: #f8fafc; border-radius: 12px; margin-bottom: 8px; }
    </style>
</head>
<body>

<div class="toast-container position-fixed top-0 end-0 p-3 mt-2 me-2" style="z-index: 9999;">
    <div id="otpToast" class="toast align-items-center border-0 shadow-lg rounded-4" style="background: linear-gradient(135deg, #1e1b4b 0%, #312e81 100%);" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex p-2">
            <div class="toast-body fw-medium text-white d-flex align-items-center">
                <i class="bi bi-shield-lock-fill text-warning me-3 fs-3"></i> 
                <div>
                    <div class="small opacity-75 mb-1">OTP <span id="toastLayanan" class="fw-bold text-white"></span></div>
                    <div>Kode: <strong class="fs-4 ms-1 text-warning font-monospace" id="toastOtpCode" style="letter-spacing: 2px;"></strong></div>
                </div>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>

<nav class="navbar navbar-expand-lg sticky-top">
    <div class="container">
        <a class="navbar-brand" href="#"><i class="bi bi-wallet2 me-2"></i>ePay.</a>
        
        <div class="d-flex align-items-center">
            <a href="login_merchant.php" target="_blank" class="btn btn-dark btn-sm me-2 fw-bold shadow-sm d-none d-md-inline-block">
                <i class="bi bi-shop-window me-1"></i>Panel Merchant
            </a>

            <?php if($_SESSION['user_id'] == 9): ?>
                <a href="admin.php" class="btn btn-warning btn-sm me-2 fw-bold shadow-sm">
                    <i class="bi bi-gear-fill me-1"></i>Admin
                </a>
                <a href="list_member.php" class="btn btn-info btn-sm me-2 fw-bold shadow-sm text-white">
                    <i class="bi bi-people-fill me-1"></i>Member
                </a>
            <?php endif; ?>
            <div class="d-none d-md-block me-3 text-end">
                <div class="fw-bold" style="font-size: 14px;"><?= htmlspecialchars($my_name) ?></div>
                <div class="text-muted font-monospace" style="font-size: 12px;"><i class="bi bi-telephone-fill me-1"></i><?= htmlspecialchars($my_hp) ?></div>
            </div>
            
            <img src="https://ui-avatars.com/api/?name=<?= urlencode($my_name) ?>&background=e9f2ff&color=0d6efd&rounded=true" alt="Avatar" width="40" class="me-3">
            
            <a href="logout.php" class="btn btn-light btn-sm text-danger fw-bold rounded-pill px-3">
                <i class="bi bi-box-arrow-right me-1"></i>Keluar
            </a>
        </div>
    </div>
</nav>

<div class="container mt-4 mb-5">
    <div class="row g-4">
        
        <div class="col-lg-5">
            <div class="wallet-card mb-4">
                <div class="d-flex justify-content-between align-items-center">
                    <div class="balance-title">Saldo Aktif</div>
                    <div class="badge bg-white text-primary rounded-pill fw-bold"><i class="bi bi-shield-check me-1"></i>ePay Plus</div>
                </div>
                <div class="balance-amount">Rp <?= number_format($current_balance, 0, ',', '.') ?></div>
                
                <div class="row row-cols-4 row-cols-md-5 g-2 mt-4 pt-3 border-top border-light border-opacity-25 justify-content-center">
                    <div class="col text-center">
                        <div class="action-btn" data-bs-toggle="modal" data-bs-target="#scanQRModal">
                            <div class="action-icon mx-auto"><i class="bi bi-qr-code-scan"></i></div>
                            <span class="action-text">Bayar</span>
                        </div>
                    </div>
                    <div class="col text-center">
                        <div class="action-btn" data-bs-toggle="modal" data-bs-target="#myQRModal">
                            <div class="action-icon mx-auto"><i class="bi bi-qr-code"></i></div>
                            <span class="action-text">Terima</span>
                        </div>
                    </div>
                    <div class="col text-center">
                        <div class="action-btn" onclick="document.getElementById('form-transfer').scrollIntoView({behavior: 'smooth'})">
                            <div class="action-icon mx-auto"><i class="bi bi-send"></i></div>
                            <span class="action-text">Kirim</span>
                        </div>
                    </div>
                    <div class="col text-center">
                        <a href="topup.php" class="action-btn text-decoration-none text-white">
                            <div class="action-icon mx-auto"><i class="bi bi-plus-lg"></i></div>
                            <span class="action-text">Top Up</span>
                        </a>
                    </div>
                    <div class="col text-center">
                        <div class="action-btn" data-bs-toggle="modal" data-bs-target="#pulsaModal">
                            <div class="action-icon mx-auto"><i class="bi bi-phone"></i></div>
                            <span class="action-text">Pulsa</span>
                        </div>
                    </div>
                    <div class="col text-center">
                        <div class="action-btn" data-bs-toggle="modal" data-bs-target="#tokenModal">
                            <div class="action-icon mx-auto"><i class="bi bi-lightning-charge"></i></div>
                            <span class="action-text">Token</span>
                        </div>
                    </div>
                    <div class="col text-center">
                        <div class="action-btn" data-bs-toggle="modal" data-bs-target="#gameModal">
                            <div class="action-icon mx-auto"><i class="bi bi-controller"></i></div>
                            <span class="action-text">Games</span>
                        </div>
                    </div>
                    <div class="col text-center">
                        <div class="action-btn" data-bs-toggle="modal" data-bs-target="#merchantModal">
                            <div class="action-icon mx-auto"><i class="bi bi-shop"></i></div>
                            <span class="action-text">Merchant</span>
                        </div>
                    </div>
                    <div class="col text-center">
                        <div class="action-btn" data-bs-toggle="modal" data-bs-target="#onlineModal">
                            <div class="action-icon mx-auto"><i class="bi bi-bag-check"></i></div>
                            <span class="action-text">Online</span>
                        </div>
                    </div>
                    <div class="col text-center">
                        <div class="action-btn" data-bs-toggle="modal" data-bs-target="#supermarketModal">
                            <div class="action-icon mx-auto" style="background: rgba(16, 185, 129, 0.4);"><i class="bi bi-cart3"></i></div>
                            <span class="action-text">Groceries</span>
                        </div>
                    </div>
                </div>
            </div>

            <?php if(!empty($recent_users)): ?>
            <div class="mb-4">
                <h6 class="fw-bold mb-3 ms-1" style="font-size: 15px;">Kirim Lagi</h6>
                <div class="d-flex gap-2 overflow-auto pb-2 hide-scrollbar">
                    <?php foreach($recent_users as $ru): ?>
                        <div class="quick-user" onclick="fillRecipient('<?= htmlspecialchars($ru['no_hp']) ?>', '<?= htmlspecialchars($ru['nama_lengkap']) ?>')">
                            <div class="avatar-circle"><?= substr($ru['nama_lengkap'], 0, 1) ?></div>
                            <div class="small fw-bold text-truncate" style="font-size: 12px;"><?= explode(' ', $ru['nama_lengkap'])[0] ?></div>
                            <div class="text-muted" style="font-size: 10px;"><?= htmlspecialchars($ru['no_hp']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="form-card" id="form-transfer">
                <h5 class="fw-bold mb-4">Transfer / Bayar <i class="bi bi-send-fill text-primary ms-1"></i></h5>
                
                <?php if ($pesan): ?>
                    <div class="alert alert-<?= $tipe_pesan ?> py-3 rounded-4 border-0 d-flex align-items-center mb-4 fw-medium shadow-sm">
                        <i class="bi <?= $tipe_pesan == 'success' ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' ?> fs-4 me-3"></i> 
                        <?= $pesan ?>
                    </div>
                <?php endif; ?>

                <form action="" method="POST">
                    <input type="hidden" name="trx_token" value="<?= htmlspecialchars($trx_token) ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Nomor HP Penerima / ID QRIS</label>
                        <div class="input-group">
                            <input type="text" id="penerima_hp" name="penerima_hp" class="form-control custom-input border-end-0" placeholder="Ketik No HP atau Scan" required onkeyup="checkRecipient(this.value)">
                            <button class="btn btn-outline-secondary border-start-0" type="button" style="border-radius: 0 16px 16px 0; border: 2px solid #f1f5f9; background: #f8fafc;" data-bs-toggle="modal" data-bs-target="#scanQRModal">
                                <i class="bi bi-qr-code-scan text-primary"></i>
                            </button>
                        </div>
                        <div id="nama_penerima" class="name-display"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Nominal (Rp)</label>
                        <input type="number" name="jumlah" class="form-control custom-input fs-5 fw-bold text-primary" placeholder="0" required min="10000">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Pesan / Catatan</label>
                        <input type="text" name="keterangan" class="form-control custom-input" placeholder="Catatan opsional...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">PIN Keamanan</label>
                        <input type="password" name="pin" class="form-control custom-input text-center" required maxlength="6" placeholder="• • • • • •" style="letter-spacing: 5px; font-size: 18px;">
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-bold text-muted ms-1">Kode OTP</label>
                        <input type="text" name="otp" class="form-control custom-input text-center text-primary fw-bold" required maxlength="10" placeholder="Klik disini untuk mendapat OTP" style="letter-spacing: 5px; font-size: 16px;" onfocus="mintaOTPDinamis('transfer', this)">
                    </div>
                    <button type="submit" name="btn_transfer" class="btn btn-action w-100 fs-6">Kirim Sekarang</button>
                </form>
            </div>
        </div>

        <div class="col-lg-7">
            <ul class="nav nav-pills mb-4 bg-white p-2 rounded-4 shadow-sm" id="pills-tab" role="tablist">
                <li class="nav-item flex-fill text-center" role="presentation">
                    <button class="nav-link active fw-bold rounded-pill w-100" id="pills-terbaru-tab" data-bs-toggle="pill" data-bs-target="#pills-terbaru" type="button" role="tab">Terbaru</button>
                </li>
                <li class="nav-item flex-fill text-center" role="presentation">
                    <button class="nav-link fw-bold rounded-pill w-100" id="pills-riwayat-tab" data-bs-toggle="pill" data-bs-target="#pills-riwayat" type="button" role="tab">Riwayat Lengkap</button>
                </li>
                <li class="nav-item flex-fill text-center" role="presentation">
                    <button class="nav-link fw-bold rounded-pill w-100" id="pills-grafik-tab" data-bs-toggle="pill" data-bs-target="#pills-grafik" type="button" role="tab">Grafik</button>
                </li>
            </ul>

            <div class="tab-content" id="pills-tabContent">
                
                <div class="tab-pane fade show active" id="pills-terbaru" role="tabpanel">
                    <?php if(empty($history)): ?>
                        <div class="text-center py-5 text-muted bg-white rounded-4 shadow-sm">
                            <i class="bi bi-receipt fs-1 mb-3 d-block opacity-50"></i>
                            <h6 class="fw-bold">Belum ada transaksi</h6>
                            <p class="small">Lakukan transfer pertamamu sekarang.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($history as $trx): 
                            $is_sender = ($trx['pengirim_wallet_id'] == $my_id);
                            $tipe = $trx['tipe_transaksi'];
                            $ket = $trx['keterangan'];
                            
                            $badge_class = 'badge-success'; $badge_text = 'Berhasil'; $badge_icon = 'bi-check-circle-fill';
                            $icon_style = '';

                            if (strpos($ket, 'Pembelian Pulsa') !== false) {
                                $title = 'Pembelian Pulsa'; $icon = 'bi-phone-fill'; $icon_color = 'text-info'; $amount_color = 'text-danger'; $sign = '-'; $counterparty = 'Provider Seluler';
                            } elseif (strpos($ket, 'Pembelian Token Listrik') !== false) {
                                $title = 'Pembelian Token PLN'; $icon = 'bi-lightning-charge-fill'; $icon_color = 'text-warning'; $amount_color = 'text-danger'; $sign = '-'; $counterparty = 'PLN';
                            } elseif (strpos($ket, 'Pembelian Voucher Game') !== false) {
                                $title = 'Top Up Game'; $icon = 'bi-controller'; $icon_color = 'text-primary'; $amount_color = 'text-danger'; $sign = '-'; $counterparty = 'Publisher Game';
                            } elseif (strpos($ket, 'Belanja Online') !== false) {
                                $title = 'Belanja E-Commerce'; $icon = 'bi-bag-fill'; $icon_color = ''; $icon_style = 'color: #f97316;'; $amount_color = 'text-danger'; $sign = '-'; $counterparty = 'Marketplace';
                            } elseif (strpos($ket, 'Pembayaran Merchant') !== false) {
                                $title = 'Belanja Merchant'; $icon = 'bi-shop'; $icon_color = ''; $icon_style = 'color: #ec4899;'; $amount_color = 'text-danger'; $sign = '-'; $counterparty = 'Merchant Partner';
                            } elseif (strpos($ket, 'Supermarket ePay') !== false) {
                                $title = 'Groceries & Supermarket'; $icon = 'bi-cart-check-fill'; $icon_color = ''; $icon_style = 'color: #10b981;'; $amount_color = 'text-danger'; $sign = '-'; $counterparty = 'ePay Supermarket';
                            } elseif ($tipe == 'topup') {
                                $title = 'Top Up Saldo'; $icon = 'bi-wallet-fill'; $icon_color = 'text-primary'; $amount_color = 'text-success'; $sign = '+'; $counterparty = 'Admin ePay';
                            } elseif ($tipe == 'withdrawal') {
                                $title = 'Penarikan / Potongan'; $icon = 'bi-cash-stack'; $icon_color = 'text-danger'; $amount_color = 'text-danger'; $sign = '-'; $counterparty = 'Admin ePay';
                            } else {
                                $title = $is_sender ? 'Transfer Keluar' : 'Dana Masuk'; $icon = $is_sender ? 'bi-arrow-up-right-circle-fill' : 'bi-arrow-down-left-circle-fill'; $icon_color = $is_sender ? 'text-danger' : 'text-success'; $amount_color = $is_sender ? 'text-danger' : 'text-success'; $sign = $is_sender ? '-' : '+';
                                $counterparty = $is_sender ? htmlspecialchars($trx['penerima']) : htmlspecialchars($trx['pengirim']); if (empty($counterparty)) $counterparty = 'Pengguna ePay';
                            }

                            if ($trx['status'] == 'pending') {
                                $title = 'Permintaan Diproses'; $icon_color = 'text-warning'; $amount_color = 'text-warning'; $icon = 'bi-clock-fill'; $badge_class = 'badge-pending'; $badge_text = 'Menunggu'; $badge_icon = 'bi-hourglass-split'; $sign = ''; $icon_style = '';
                            } elseif ($trx['status'] == 'gagal' || $trx['status'] == 'ditolak') {
                                $title = 'Transaksi Gagal'; $icon_color = 'text-secondary'; $amount_color = 'text-secondary'; $icon = 'bi-x-circle-fill'; $badge_class = 'badge-danger-custom'; $badge_text = 'Gagal'; $badge_icon = 'bi-x-circle-fill'; $sign = ''; $icon_style = '';
                            }
                        ?>
                        <div class="receipt-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center">
                                    <i class="bi <?= $icon ?> fs-1 <?= $icon_color ?> me-3" style="<?= $icon_style ?>"></i>
                                    <div>
                                        <h6 class="mb-0 fw-bold"><?= $title ?></h6>
                                        <small class="text-muted fw-medium"><?= date('d M Y, H:i', strtotime($trx['created_at'])) ?></small>
                                    </div>
                                </div>
                                <div class="status-badge <?= $badge_class ?>"><i class="bi <?= $badge_icon ?> me-1"></i> <?= $badge_text ?></div>
                            </div>
                            <div class="text-center">
                                <div class="amount-display <?= $amount_color ?>"><?= $sign ?> Rp <?= number_format($trx['jumlah'], 0, ',', '.') ?></div>
                            </div>
                            <div class="dashed-line"></div>
                            <div class="detail-row">
                                <span class="detail-label"><?= (strpos($ket, 'Pembelian') !== false || strpos($ket, 'Merchant') !== false || strpos($ket, 'Belanja') !== false || strpos($ket, 'Supermarket') !== false) ? 'Layanan' : ($is_sender ? 'Tujuan/Penerima' : 'Pengirim') ?></span>
                                <span class="detail-value"><?= $counterparty ?></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">ID Referensi</span>
                                <span class="detail-value font-monospace text-muted" style="font-size: 12px;"><?= $trx['kode_referensi'] ?></span>
                            </div>
                            <?php if(!empty($trx['keterangan'])): ?>
                            <div class="detail-row mt-3 pt-3" style="border-top: 1px solid #f1f5f9;">
                                <span class="detail-label"><i class="bi bi-chat-left-text me-2"></i>Detail Transaksi</span>
                                <span class="detail-value text-wrap text-end fst-italic" style="max-width: 60%; font-weight: 500; font-size: 11px;">"<?= htmlspecialchars($trx['keterangan']) ?>"</span>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="tab-pane fade" id="pills-riwayat" role="tabpanel">
                    <div class="history-scroll hide-scrollbar">
                        <?php if(empty($full_history)): ?>
                            <div class="text-center py-5 text-muted bg-white rounded-4 shadow-sm">
                                <i class="bi bi-receipt fs-1 mb-3 d-block opacity-50"></i>
                                <h6 class="fw-bold">Belum ada transaksi</h6>
                            </div>
                        <?php else: ?>
                            <?php foreach ($full_history as $trx): 
                                $is_sender = ($trx['pengirim_wallet_id'] == $my_id);
                                $tipe = $trx['tipe_transaksi'];
                                $ket = $trx['keterangan'];
                                
                                $badge_class = 'badge-success'; $badge_text = 'Berhasil'; $badge_icon = 'bi-check-circle-fill';
                                $icon_style = '';

                                if (strpos($ket, 'Pembelian Pulsa') !== false) {
                                    $title = 'Pembelian Pulsa'; $icon = 'bi-phone-fill'; $icon_color = 'text-info'; $amount_color = 'text-danger'; $sign = '-'; $counterparty = 'Provider Seluler';
                                } elseif (strpos($ket, 'Pembelian Token Listrik') !== false) {
                                    $title = 'Pembelian Token PLN'; $icon = 'bi-lightning-charge-fill'; $icon_color = 'text-warning'; $amount_color = 'text-danger'; $sign = '-'; $counterparty = 'PLN';
                                } elseif (strpos($ket, 'Pembelian Voucher Game') !== false) {
                                    $title = 'Top Up Game'; $icon = 'bi-controller'; $icon_color = 'text-primary'; $amount_color = 'text-danger'; $sign = '-'; $counterparty = 'Publisher Game';
                                } elseif (strpos($ket, 'Belanja Online') !== false) {
                                    $title = 'Belanja E-Commerce'; $icon = 'bi-bag-fill'; $icon_color = ''; $icon_style = 'color: #f97316;'; $amount_color = 'text-danger'; $sign = '-'; $counterparty = 'Marketplace';
                                } elseif (strpos($ket, 'Pembayaran Merchant') !== false) {
                                    $title = 'Belanja Merchant'; $icon = 'bi-shop'; $icon_color = ''; $icon_style = 'color: #ec4899;'; $amount_color = 'text-danger'; $sign = '-'; $counterparty = 'Merchant Partner';
                                } elseif (strpos($ket, 'Supermarket ePay') !== false) {
                                    $title = 'Groceries & Supermarket'; $icon = 'bi-cart-check-fill'; $icon_color = ''; $icon_style = 'color: #10b981;'; $amount_color = 'text-danger'; $sign = '-'; $counterparty = 'ePay Supermarket';
                                } elseif ($tipe == 'topup') {
                                    $title = 'Top Up Saldo'; $icon = 'bi-wallet-fill'; $icon_color = 'text-primary'; $amount_color = 'text-success'; $sign = '+'; $counterparty = 'Admin ePay';
                                } elseif ($tipe == 'withdrawal') {
                                    $title = 'Penarikan / Potongan'; $icon = 'bi-cash-stack'; $icon_color = 'text-danger'; $amount_color = 'text-danger'; $sign = '-'; $counterparty = 'Admin ePay';
                                } else {
                                    $title = $is_sender ? 'Transfer Keluar' : 'Dana Masuk'; $icon = $is_sender ? 'bi-arrow-up-right-circle-fill' : 'bi-arrow-down-left-circle-fill'; $icon_color = $is_sender ? 'text-danger' : 'text-success'; $amount_color = $is_sender ? 'text-danger' : 'text-success'; $sign = $is_sender ? '-' : '+';
                                    $counterparty = $is_sender ? htmlspecialchars($trx['penerima']) : htmlspecialchars($trx['pengirim']); if (empty($counterparty)) $counterparty = 'Pengguna ePay';
                                }

                                if ($trx['status'] == 'pending') {
                                    $title = 'Permintaan Diproses'; $icon_color = 'text-warning'; $amount_color = 'text-warning'; $icon = 'bi-clock-fill'; $badge_class = 'badge-pending'; $badge_text = 'Menunggu'; $badge_icon = 'bi-hourglass-split'; $sign = ''; $icon_style = '';
                                } elseif ($trx['status'] == 'gagal' || $trx['status'] == 'ditolak') {
                                    $title = 'Transaksi Gagal'; $icon_color = 'text-secondary'; $amount_color = 'text-secondary'; $icon = 'bi-x-circle-fill'; $badge_class = 'badge-danger-custom'; $badge_text = 'Gagal'; $badge_icon = 'bi-x-circle-fill'; $sign = ''; $icon_style = '';
                                }
                            ?>
                            <div class="receipt-card mb-3 p-3">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div class="d-flex align-items-center">
                                        <i class="bi <?= $icon ?> fs-3 <?= $icon_color ?> me-3" style="<?= $icon_style ?>"></i>
                                        <div>
                                            <h6 class="mb-0 fw-bold" style="font-size: 15px;"><?= $title ?></h6>
                                            <small class="text-muted" style="font-size: 11px;"><?= date('d M Y, H:i', strtotime($trx['created_at'])) ?> • <?= $counterparty ?></small>
                                        </div>
                                    </div>
                                    <div class="text-end">
                                        <div class="<?= $amount_color ?> fw-bold" style="font-size: 15px;"><?= $sign ?> Rp <?= number_format($trx['jumlah'], 0, ',', '.') ?></div>
                                        <span class="status-badge <?= $badge_class ?> mt-1 py-1 px-2" style="font-size: 10px;"><?= $badge_text ?></span>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="tab-pane fade" id="pills-grafik" role="tabpanel">
                    <div class="bg-white p-4 rounded-4 shadow-sm mb-4" style="position: sticky; top: 100px; z-index: 10;">
                        <h6 class="fw-bold mb-3"><i class="bi bi-graph-up-arrow text-primary me-2"></i>Aktivitas Minggu Ini</h6>
                        <div style="position: relative; height: 280px; width: 100%;">
                            <canvas id="financeChart"></canvas>
                        </div>
                    </div>
                </div>

            </div>
        </div>

    </div>
</div>

<div class="modal fade" id="myQRModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content text-center p-4">
      <div class="modal-header border-0 pb-0 justify-content-center position-relative">
        <h5 class="fw-bold mb-0">Terima Dana</h5>
        <button type="button" class="btn-close position-absolute end-0 me-3" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="text-muted small mb-4">Tunjukkan QR ini ke sesama pengguna ePay untuk menerima saldo.</p>
        <div class="bg-light p-4 rounded-4 d-inline-block shadow-sm border mb-4">
            <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=<?= urlencode($my_hp) ?>" alt="QR Code Saya" class="img-fluid">
        </div>
        <h4 class="fw-bold text-primary mb-0"><?= htmlspecialchars($my_name) ?></h4>
        <p class="text-muted font-monospace mt-1">No HP: <?= htmlspecialchars($my_hp) ?></p>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="scanQRModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content p-3">
      <div class="modal-header border-0 pb-0">
        <h5 class="fw-bold mb-0"><i class="bi bi-qr-code-scan me-2 text-primary"></i>Scan QRIS ePay</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" id="closeScanner"></button>
      </div>
      <div class="modal-body text-center">
        <p class="text-muted small mb-3">Arahkan kamera ke QR Code penerima.</p>
        <div id="reader"></div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="pulsaModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content p-3">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold mb-0"><i class="bi bi-phone text-primary me-2"></i>Beli Pulsa</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form action="" method="POST">
                    <input type="hidden" name="trx_token" value="<?= htmlspecialchars($trx_token) ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Nomor Handphone</label>
                        <input type="number" name="nomor_tujuan" class="form-control custom-input" placeholder="0812xxxxxx" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Pilih Nominal</label>
                        <select name="jumlah" class="form-select custom-input" required>
                            <option value="">-- Pilih Nominal --</option>
                            <option value="10000">Pulsa 10.000</option>
                            <option value="25000">Pulsa 25.000</option>
                            <option value="50000">Pulsa 50.000</option>
                            <option value="100000">Pulsa 100.000</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">PIN Keamanan</label>
                        <input type="password" name="pin" class="form-control custom-input text-center" required maxlength="6" placeholder="• • • • • •" style="letter-spacing: 5px; font-size: 18px;">
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-bold text-muted ms-1">Kode OTP</label>
                        <input type="text" name="otp" class="form-control custom-input text-center text-primary fw-bold" required maxlength="10" placeholder="Klik disini untuk mendapat OTP" style="letter-spacing: 5px; font-size: 16px;" onfocus="mintaOTPDinamis('pulsa', this)">
                    </div>
                    <button type="submit" name="btn_pulsa" class="btn btn-action w-100 fs-6">Beli Pulsa</button>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="tokenModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content p-3">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold mb-0"><i class="bi bi-lightning-charge text-warning me-2"></i>Token Listrik PLN</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form action="" method="POST">
                    <input type="hidden" name="trx_token" value="<?= htmlspecialchars($trx_token) ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">No. Meter / ID Pelanggan</label>
                        <input type="number" name="nomor_tujuan" class="form-control custom-input" placeholder="Contoh: 1122334455" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Pilih Nominal</label>
                        <select name="jumlah" class="form-select custom-input" required>
                            <option value="">-- Pilih Nominal --</option>
                            <option value="20000">Token 20.000</option>
                            <option value="50000">Token 50.000</option>
                            <option value="100000">Token 100.000</option>
                            <option value="200000">Token 200.000</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">PIN Keamanan</label>
                        <input type="password" name="pin" class="form-control custom-input text-center" required maxlength="6" placeholder="• • • • • •" style="letter-spacing: 5px; font-size: 18px;">
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-bold text-muted ms-1">Kode OTP</label>
                        <input type="text" name="otp" class="form-control custom-input text-center text-primary fw-bold" required maxlength="10" placeholder="Klik disini untuk mendapat OTP" style="letter-spacing: 5px; font-size: 16px;" onfocus="mintaOTPDinamis('token', this)">
                    </div>
                    <button type="submit" name="btn_token" class="btn w-100 fs-6 text-white fw-bold shadow-sm" style="background-color: #f59e0b; border-radius: 16px; padding: 16px;">Beli Token</button>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="gameModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content p-3">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold mb-0"><i class="bi bi-controller text-primary me-2"></i>Top Up Games</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form action="" method="POST">
                    <input type="hidden" name="trx_token" value="<?= htmlspecialchars($trx_token) ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Pilih Game</label>
                        <select name="game_pilihan" class="form-select custom-input" required>
                            <option value="">-- Pilih Game --</option>
                            <option value="Valorant">Valorant (Riot Points)</option>
                            <option value="Mobile Legends">Mobile Legends (Diamonds)</option>
                            <option value="Free Fire">Free Fire (Diamonds)</option>
                            <option value="PUBG Mobile">PUBG Mobile (UC)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Player ID / Username</label>
                        <input type="text" name="player_id" class="form-control custom-input" placeholder="Masukkan ID Game" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Pilih Nominal</label>
                        <select name="jumlah" class="form-select custom-input" required>
                            <option value="">-- Pilih Nominal --</option>
                            <option value="15000">Rp 15.000</option>
                            <option value="50000">Rp 50.000</option>
                            <option value="100000">Rp 100.000</option>
                            <option value="300000">Rp 300.000</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">PIN Keamanan</label>
                        <input type="password" name="pin" class="form-control custom-input text-center" required maxlength="6" placeholder="• • • • • •" style="letter-spacing: 5px; font-size: 18px;">
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-bold text-muted ms-1">Kode OTP</label>
                        <input type="text" name="otp" class="form-control custom-input text-center text-primary fw-bold" required maxlength="10" placeholder="Klik disini untuk mendapat OTP" style="letter-spacing: 5px; font-size: 16px;" onfocus="mintaOTPDinamis('game', this)">
                    </div>
                    <button type="submit" name="btn_game" class="btn btn-action w-100 fs-6" style="background-color: #8b5cf6;">Top Up Game</button>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="merchantModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content p-3">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold mb-0" style="color: #ec4899;"><i class="bi bi-shop me-2"></i>Bayar Merchant</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form action="" method="POST">
                    <input type="hidden" name="trx_token" value="<?= htmlspecialchars($trx_token) ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Pilih Merchant</label>
                        <select name="nama_merchant" class="form-select custom-input" required>
                            <option value="">-- Pilih Merchant --</option>
                            <option value="Mie Hat">Mie Hat</option>
                            <option value="Alfamart">Alfamart</option>
                            <option value="Indomaret">Indomaret</option>
                            <option value="Kopi Kenangan">Kopi Kenangan</option>
                            <option value="UMKM Lainnya">UMKM Lainnya</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Nominal Belanja (Rp)</label>
                        <input type="number" name="jumlah" class="form-control custom-input fs-5 fw-bold text-primary" placeholder="0" required min="1000">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Nomor Struk / Catatan</label>
                        <input type="text" name="kode_struk" class="form-control custom-input" placeholder="Opsional (Contoh: INV-001)">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">PIN Keamanan</label>
                        <input type="password" name="pin" class="form-control custom-input text-center" required maxlength="6" placeholder="• • • • • •" style="letter-spacing: 5px; font-size: 18px;">
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-bold text-muted ms-1">Kode OTP</label>
                        <input type="text" name="otp" class="form-control custom-input text-center text-primary fw-bold" required maxlength="10" placeholder="Klik disini untuk mendapat OTP" style="letter-spacing: 5px; font-size: 16px;" onfocus="mintaOTPDinamis('merchant', this)">
                    </div>
                    <button type="submit" name="btn_merchant" class="btn btn-action w-100 fs-6" style="background-color: #ec4899;">Bayar Sekarang</button>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="onlineModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content p-3">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold mb-0" style="color: #f97316;"><i class="bi bi-bag-fill me-2"></i>Belanja Online</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form action="" method="POST">
                    <input type="hidden" name="trx_token" value="<?= htmlspecialchars($trx_token) ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Platform E-Commerce</label>
                        <select name="platform_belanja" class="form-select custom-input" required>
                            <option value="">-- Pilih Platform --</option>
                            <option value="Shopee">Shopee</option>
                            <option value="Tokopedia">Tokopedia</option>
                            <option value="Lazada">Lazada</option>
                            <option value="TikTok Shop">TikTok Shop</option>
                            <option value="Blibli">Blibli</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Nomor Virtual Account / Tagihan</label>
                        <input type="number" name="kode_pembayaran" class="form-control custom-input" placeholder="Contoh: 8800123456" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">Total Tagihan (Rp)</label>
                        <input type="number" name="jumlah" class="form-control custom-input fs-5 fw-bold text-primary" placeholder="0" required min="1000">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted ms-1">PIN Keamanan</label>
                        <input type="password" name="pin" class="form-control custom-input text-center" required maxlength="6" placeholder="• • • • • •" style="letter-spacing: 5px; font-size: 18px;">
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-bold text-muted ms-1">Kode OTP</label>
                        <input type="text" name="otp" class="form-control custom-input text-center text-primary fw-bold" required maxlength="10" placeholder="Klik disini untuk mendapat OTP" style="letter-spacing: 5px; font-size: 16px;" onfocus="mintaOTPDinamis('online', this)">
                    </div>
                    <button type="submit" name="btn_online" class="btn btn-action w-100 fs-6 text-white" style="background-color: #f97316;">Bayar Tagihan</button>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="supermarketModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content p-3" style="background-color: #f8fafc;">
            <div class="modal-header border-0 pb-0 d-flex justify-content-between align-items-center">
                <h5 class="fw-bold mb-0" style="color: #10b981;"><i class="bi bi-cart3 me-2"></i>ePay Supermarket</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                
                <div class="input-group mb-4 shadow-sm">
                    <span class="input-group-text bg-white border-end-0 border-2" style="border-color: #e2e8f0; border-radius: 16px 0 0 16px;"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="cariBarang" class="form-control border-start-0 border-2 py-3" placeholder="Cari beras, minyak, gula..." style="border-color: #e2e8f0; border-radius: 0 16px 16px 0;" onkeyup="filterBarang()">
                </div>

                <div class="row">
                    <div class="col-md-7 mb-4 mb-md-0">
                        <h6 class="fw-bold mb-3 small text-muted">Katalog Produk</h6>
                        <div class="row row-cols-2 g-3" id="daftarBarang" style="max-height: 400px; overflow-y: auto;">
                            </div>
                    </div>

                    <div class="col-md-5">
                        <div class="bg-white p-3 rounded-4 shadow-sm h-100 d-flex flex-column">
                            <h6 class="fw-bold mb-3 small text-muted"><i class="bi bi-basket2-fill text-success me-1"></i>Keranjang Saya</h6>
                            
                            <div id="keranjangItems" class="flex-grow-1 overflow-auto hide-scrollbar" style="max-height: 200px;">
                                </div>
                            
                            <div class="mt-3 pt-3 border-top">
                                <div class="d-flex justify-content-between fw-bold mb-3">
                                    <span>Total:</span>
                                    <span class="text-success fs-5">Rp <span id="displayTotalBelanja">0</span></span>
                                </div>
                                
                                <form action="" method="POST">
                                    <input type="hidden" name="trx_token" value="<?= htmlspecialchars($trx_token) ?>">
                                    <input type="hidden" name="keranjang_belanja" id="inputDataKeranjang">
                                    <input type="hidden" name="jumlah_supermarket" id="inputTotalBelanja" value="0">
                                    
                                    <div class="mb-3">
                                        <input type="password" name="pin" class="form-control custom-input text-center" required maxlength="6" placeholder="PIN ePay Anda" style="letter-spacing: 3px;">
                                    </div>
                                    <div class="mb-4">
                                        <input type="text" name="otp" class="form-control custom-input text-center text-primary fw-bold" required maxlength="10" placeholder="Klik u/ mendapat OTP" style="letter-spacing: 3px;" onfocus="mintaOTPDinamis('supermarket', this)">
                                    </div>
                                    <button type="submit" name="btn_supermarket" id="btnCheckout" class="btn btn-action w-100 fw-bold" style="background-color: #10b981;" disabled>Bayar Sekarang</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // ==========================================
    // FUNGSI NOTIFIKASI OTP OTOMATIS (AJAX)
    // ==========================================
    function mintaOTPDinamis(jenisTransaksi, element) {
        // Mencegah spam klik bertubi-tubi
        if (element.getAttribute('data-otp-requested') === 'true') return;
        
        // Ubah teks sementara saat loading
        element.placeholder = "Meminta OTP...";
        
        fetch('generate_otp.php?jenis=' + jenisTransaksi)
            .then(response => response.json())
            .then(data => {
                if(data.status === 'success') {
                    document.getElementById('toastLayanan').innerText = data.layanan;
                    document.getElementById('toastOtpCode').innerText = data.otp;
                    
                    const toastEl = document.getElementById('otpToast');
                    const toast = new bootstrap.Toast(toastEl, { autohide: false });
                    toast.show();
                    
                    element.placeholder = "Masukkan Kode OTP";
                    element.setAttribute('data-otp-requested', 'true');
                    
                    // User baru bisa minta OTP lagi setelah 10 detik
                    setTimeout(() => { element.setAttribute('data-otp-requested', 'false'); }, 10000);
                }
            }).catch(err => {
                console.error("Gagal mengambil OTP:", err);
                element.placeholder = "Gagal. Klik lagi.";
            });
    }

    let financeChart;

    document.addEventListener('DOMContentLoaded', function() {
        const ctx = document.getElementById('financeChart');
        if (ctx) {
            financeChart = new Chart(ctx.getContext('2d'), {
                type: 'line',
                data: {
                    labels: <?= json_encode($chart_dates) ?>,
                    datasets: [
                        {
                            label: 'Pemasukan',
                            data: <?= json_encode($chart_incomes) ?>,
                            borderColor: '#10b981',
                            backgroundColor: 'rgba(16, 185, 129, 0.1)',
                            borderWidth: 2,
                            tension: 0.3,
                            fill: true,
                            pointBackgroundColor: '#10b981',
                            pointRadius: 4
                        },
                        {
                            label: 'Pengeluaran',
                            data: <?= json_encode($chart_expenses) ?>,
                            borderColor: '#ef4444',
                            backgroundColor: 'rgba(239, 68, 68, 0.1)',
                            borderWidth: 2,
                            tension: 0.3,
                            fill: true,
                            pointBackgroundColor: '#ef4444',
                            pointRadius: 4
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { position: 'top', labels: { usePointStyle: true, boxWidth: 8 } },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    let label = context.dataset.label || '';
                                    if (label) { label += ': '; }
                                    if (context.parsed.y !== null) {
                                        label += new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR' }).format(context.parsed.y);
                                    }
                                    return label;
                                }
                            }
                        }
                    },
                    scales: {
                        y: { 
                            beginAtZero: true, 
                            grid: { borderDash: [2, 4], color: '#f1f5f9' }, 
                            ticks: { callback: function(value) { return 'Rp ' + (value/1000) + 'k'; } } 
                        },
                        x: { grid: { display: false } }
                    }
                }
            });
        }

        const tabGrafik = document.getElementById('pills-grafik-tab');
        if(tabGrafik) {
            tabGrafik.addEventListener('shown.bs.tab', function (e) {
                if(financeChart) financeChart.resize();
            });
        }
        
        // Render Produk Supermarket saat halaman dimuat
        renderProducts();
        // Set state awal keranjang kosong
        updateCartUI(); 
    });

    // ==========================================
    // LOGIKA SUPERMARKET E-GROCERIES
    // ==========================================
    const dbProduk = [
        { id: 1, nama: 'Beras Maknyus 5kg', harga: 75000, icon: 'bi-box-seam' },
        { id: 2, nama: 'Minyak Bimoli 2L', harga: 38000, icon: 'bi-droplet-half' },
        { id: 3, nama: 'Gula Gulaku 1kg', harga: 16500, icon: 'bi-egg-fried' },
        { id: 4, nama: 'Telur Ayam 1kg', harga: 29000, icon: 'bi-egg' },
        { id: 5, nama: 'Indomie Goreng (Dus)', harga: 115000, icon: 'bi-box' },
        { id: 6, nama: 'Susu UHT Bear Brand', harga: 19500, icon: 'bi-cup-straw' },
        { id: 7, nama: 'Kecap Bango 520ml', harga: 24000, icon: 'bi-bottle' },
        { id: 8, nama: 'Sabun Mandi Lifebuoy', harga: 15000, icon: 'bi-droplet' },
    ];

    let cartArray = [];

    function formatRupiah(angka) {
        return angka.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
    }

    function renderProducts() {
        const container = document.getElementById('daftarBarang');
        container.innerHTML = '';
        dbProduk.forEach(p => {
            container.innerHTML += `
                <div class="col item-pencarian" data-nama="${p.nama.toLowerCase()}">
                    <div class="product-card" onclick="addToCart(${p.id}, '${p.nama}', ${p.harga})">
                        <div class="product-icon"><i class="bi ${p.icon}"></i></div>
                        <div class="fw-bold small mb-1" style="font-size: 11px;">${p.nama}</div>
                        <div class="text-success fw-bold" style="font-size: 13px;">Rp ${formatRupiah(p.harga)}</div>
                    </div>
                </div>
            `;
        });
    }

    function filterBarang() {
        let input = document.getElementById('cariBarang').value.toLowerCase();
        let items = document.getElementsByClassName('item-pencarian');
        
        for (let i = 0; i < items.length; i++) {
            let nama = items[i].getAttribute('data-nama');
            if (nama.includes(input)) {
                items[i].style.display = "";
            } else {
                items[i].style.display = "none";
            }
        }
    }

    function addToCart(id, nama, harga) {
        let existingItem = cartArray.find(item => item.id === id);
        if (existingItem) {
            existingItem.qty += 1;
        } else {
            cartArray.push({ id: id, nama: nama, harga: harga, qty: 1 });
        }
        updateCartUI();
    }

    function removeCartItem(id) {
        cartArray = cartArray.filter(item => item.id !== id);
        updateCartUI();
    }

    function updateCartUI() {
        const cartDiv = document.getElementById('keranjangItems');
        const displayTotal = document.getElementById('displayTotalBelanja');
        const inputTotal = document.getElementById('inputTotalBelanja');
        const inputKeranjang = document.getElementById('inputDataKeranjang');
        const btnCheckout = document.getElementById('btnCheckout');

        let totalHarga = 0;
        let keranjangTextArr = [];

        if (cartArray.length === 0) {
            cartDiv.innerHTML = '<p class="text-center text-muted small mt-4" id="emptyCartMsg">Keranjang kosong. Pilih barang di samping.</p>';
            displayTotal.innerText = '0';
            inputTotal.value = '0';
            inputKeranjang.value = '';
            btnCheckout.disabled = true;
            return;
        }

        let htmlKeranjang = '';

        cartArray.forEach(item => {
            let subtotal = item.harga * item.qty;
            totalHarga += subtotal;
            keranjangTextArr.push(`${item.nama} (x${item.qty})`);

            htmlKeranjang += `
                <div class="cart-item shadow-sm">
                    <div>
                        <div class="fw-bold" style="font-size: 11px;">${item.nama}</div>
                        <div class="text-muted" style="font-size: 10px;">${item.qty} x Rp ${formatRupiah(item.harga)}</div>
                    </div>
                    <div class="d-flex align-items-center">
                        <span class="fw-bold text-success me-2" style="font-size: 12px;">Rp ${formatRupiah(subtotal)}</span>
                        <i class="bi bi-x-circle text-danger" style="cursor:pointer;" onclick="removeCartItem(${item.id})"></i>
                    </div>
                </div>
            `;
        });

        cartDiv.innerHTML = htmlKeranjang;
        displayTotal.innerText = formatRupiah(totalHarga);
        inputTotal.value = totalHarga;
        inputKeranjang.value = keranjangTextArr.join(", ");
        btnCheckout.disabled = false;
    }

    // ==========================================
    // LOGIKA QR SCANNER (SMART SCANNER)
    // ==========================================
    function checkRecipient(hp) {
        const display = document.getElementById('nama_penerima');
        if (hp.length >= 10) {
            fetch('get_user.php?hp=' + hp)
                .then(response => response.json())
                .then(data => {
                    if (data.nama_lengkap) {
                        display.innerHTML = "<i class='bi bi-person-check-fill me-1'></i> " + data.nama_lengkap;
                        display.style.color = (data.nama_lengkap === 'Tidak ditemukan') ? '#ef4444' : '#4f46e5';
                    }
                }).catch(err => console.log(err));
        } else { display.innerHTML = ""; }
    }

    function fillRecipient(hp, nama) {
        document.getElementById('penerima_hp').value = hp;
        document.getElementById('nama_penerima').innerHTML = "<i class='bi bi-person-check-fill me-1'></i> " + nama;
        document.getElementById('nama_penerima').style.color = '#4f46e5';
        document.getElementById('form-transfer').scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    let html5QrcodeScanner = null;
    const scanModalEl = document.getElementById('scanQRModal');

    scanModalEl.addEventListener('shown.bs.modal', function () {
        html5QrcodeScanner = new Html5Qrcode("reader");
        const config = { fps: 10, qrbox: { width: 200, height: 200 }, aspectRatio: 1.0 };
        
        html5QrcodeScanner.start({ facingMode: "environment" }, config, 
            (decodedText, decodedResult) => {
                html5QrcodeScanner.stop().then(() => {
                    var modal = bootstrap.Modal.getInstance(scanModalEl);
                    modal.hide();

                    // MENDETEKSI JIKA YANG DISCAN ADALAH QR DARI PANEL MERCHANT
                    if (decodedText.startsWith("MERCHANT:")) {
                        let data = decodedText.split(":");
                        let namaMerchant = data[1]; 
                        let nominalTagihan = data[2]; 
                        let nomorInvoice = data[3]; 

                        // Buka Modal Merchant 
                        var merchantModal = new bootstrap.Modal(document.getElementById('merchantModal'));
                        merchantModal.show();

                        // Isi otomatis nama merchant ke dropdown
                        let selectMerchant = document.querySelector('select[name="nama_merchant"]');
                        let optionAda = Array.from(selectMerchant.options).some(opt => opt.value.toLowerCase() === namaMerchant.toLowerCase());
                        
                        if(!optionAda) {
                            let opsiBaru = new Option(namaMerchant, namaMerchant);
                            selectMerchant.add(opsiBaru);
                        }
                        selectMerchant.value = namaMerchant;

                        // Isi data otomatis ke form potong saldo Merchant
                        document.querySelector('#merchantModal input[name="jumlah"]').value = nominalTagihan;
                        document.querySelector('#merchantModal input[name="kode_struk"]').value = nomorInvoice;
                        
                        // Kunci nominal agar tidak bisa diedit
                        document.querySelector('#merchantModal input[name="jumlah"]').readOnly = true;

                        alert(`Tagihan dari ${namaMerchant} sebesar Rp ${parseInt(nominalTagihan).toLocaleString('id-ID')} ditemukan!\nSilakan masukkan PIN dan OTP Anda untuk membayar.`);

                    } else {
                        // LOGIKA TRANFSER SESAMA EPAY PENGGUNA
                        document.getElementById('penerima_hp').value = decodedText;
                        checkRecipient(decodedText);
                        document.getElementById('form-transfer').scrollIntoView({ behavior: 'smooth', block: 'center' });
                        alert("QR Berhasil dipindai! Silakan masukkan nominal transfer.");
                    }
                });
            },
            (errorMessage) => { }
        ).catch((err) => {
            alert("Gagal mengakses kamera. Pastikan browser diizinkan mengakses kamera.");
        });
    });

    scanModalEl.addEventListener('hidden.bs.modal', function () {
        if (html5QrcodeScanner) {
            html5QrcodeScanner.stop().catch(err => console.log(err));
        }
    });
</script>

</body>
</html>