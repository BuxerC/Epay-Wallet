<?php
session_start();
// Menghapus semua data session
session_unset();
session_destroy();

// Mengarahkan kembali ke halaman login
echo "<script>
        alert('Anda telah berhasil keluar.');
        window.location.href = 'login_merchant.php';
      </script>";
exit;
?>