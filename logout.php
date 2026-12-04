<?php
// 1. Mulai sesi untuk mendeteksi sesi mana yang sedang aktif
session_start();

// 2. Kosongkan semua data (variabel) yang ada di dalam sesi
session_unset();

// 3. Hancurkan sesi sepenuhnya dari memori server
session_destroy();

// 4. Arahkan (redirect) pengguna kembali ke halaman login
header("Location: login.php");
exit();
?>