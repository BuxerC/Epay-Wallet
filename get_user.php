<?php
// get_user.php
header('Content-Type: application/json');
$host = 'localhost'; $dbname = 'epay_db'; $username = 'root'; $password = ''; 

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    if(isset($_GET['hp'])){
        $hp = $_GET['hp'];
        $stmt = $pdo->prepare("SELECT nama_lengkap FROM users WHERE no_hp = ?");
        $stmt->execute([$hp]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if($user){
            echo json_encode(['nama_lengkap' => $user['nama_lengkap']]);
        } else {
            echo json_encode(['nama_lengkap' => 'Tidak ditemukan']);
        }
    }
} catch (PDOException $e) { echo json_encode(['error' => 'Gagal']); }