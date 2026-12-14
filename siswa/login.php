<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

$pesan = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $loginInput = trim($_POST["email"] ?? "");
    $password   = $_POST["password"] ?? "";

    // 1. Cek di tabel 'admin' berdasarkan Username
    $stmtAdmin = $conn->prepare(
        "SELECT Id_Admin, Nama_Admin, Username, Password FROM admin WHERE Username = ? LIMIT 1"
    );
    if ($stmtAdmin) {
        $stmtAdmin->bind_param("s", $loginInput);
        $stmtAdmin->execute();
        $resAdmin = $stmtAdmin->get_result();

        if ($resAdmin && $resAdmin->num_rows === 1) {
            $adminRow = $resAdmin->fetch_assoc();
            $storedPass = (string) $adminRow["Password"];

            if (password_verify($password, $storedPass) || hash_equals($storedPass, $password)) {
                $_SESSION["id_anggota"] = $adminRow["Id_Admin"];
                $_SESSION["nama"]       = $adminRow["Nama_Admin"];
                $_SESSION["username"]   = $adminRow["Username"];
                $_SESSION["role"]       = "admin";

                $stmtAdmin->close();
                header("Location: ../admin/dashboard_admin.php");
                exit;
            }
        }
        $stmtAdmin->close();
    }

    // 2. Jika bukan admin, cek di tabel 'anggota' berdasarkan Email atau Username
    $stmtAnggota = $conn->prepare(
        "SELECT id_anggota, Nama, Email, Username, Password, Role
         FROM anggota
         WHERE LOWER(Email) = LOWER(?) OR Username = ?
         LIMIT 1"
    );
    if ($stmtAnggota) {
        $stmtAnggota->bind_param("ss", $loginInput, $loginInput);
        $stmtAnggota->execute();
        $resAnggota = $stmtAnggota->get_result();

        if ($resAnggota && $resAnggota->num_rows === 1) {
            $user = $resAnggota->fetch_assoc();
            $storedPass = (string) $user["Password"];

            if (password_verify($password, $storedPass) || hash_equals($storedPass, $password)) {
                $role = strtolower((string) ($user["Role"] ?? "siswa"));
                $_SESSION["id_anggota"] = $user["id_anggota"];
                $_SESSION["nama"]       = $user["Nama"];
                $_SESSION["email"]      = $user["Email"];
                $_SESSION["username"]   = $user["Username"];
                $_SESSION["role"]       = $role;

                $stmtAnggota->close();
                if ($role === "admin") {
                    header("Location: ../admin/dashboard_admin.php");
                    exit;
                } else {
                    header("Location: dashboard_siswa.php");
                    exit;
                }
            }
        }
        $stmtAnggota->close();
    }

    $pesan = "Email/Username atau password salah!";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BookSpace - Login</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

    <div class="login-container">
        <div class="login-card">

            <div class="logo">
                <span class="logo-icon">📚</span>
                <h1>BookSpace</h1>
            </div>

            <h2>Selamat Datang!</h2>

            <p class="subtitle">
                Silakan login menggunakan Email (Siswa) atau Username (Admin).
            </p>

            <?php if ($pesan !== ""): ?>
                <p style="color: #c63b3b; margin-bottom: 12px;">
                    <?= htmlspecialchars($pesan) ?>
                </p>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="form-group">
                    <label for="email">Email / Username</label>
                    <input
                        type="text"
                        id="email"
                        name="email"
                        placeholder="Masukkan email atau username Anda"
                        required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Masukkan password Anda"
                        required>
                </div>

                <button type="submit">Login</button>
            </form>

            <p class="register-text">
                Belum memiliki akun?
                <a href="register.php">Daftar</a>
            </p>

            <div class="footer">
                <p>BookSpace Digital Library</p>
            </div>

        </div>
    </div>

</body>
</html>