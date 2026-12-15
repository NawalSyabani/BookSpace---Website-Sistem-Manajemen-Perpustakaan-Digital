<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Kosongkan semua data session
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
        (bool) $params["secure"],
        (bool) $params["httponly"]
    );
}

// Hancurkan session dan tutup penulisan session
session_destroy();
session_write_close();

// Cegah browser menyimpan halaman terautentikasi di cache
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Location: ../siswa/login.php");
exit;