<?php
session_start();

// Kosongkan semua variabel session
$_SESSION = [];

// Hapus cookie session di browser jika digunakan
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        "",
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Hancurkan session di server
session_destroy();

// Arahkan kembali ke halaman login siswa
header("Location: ../siswa/login.php");
exit;