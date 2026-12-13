<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

$pesan = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"]);
    $password = $_POST["password"];

    $stmt = $conn->prepare(
        "SELECT id_anggota, Nama, Email, Password, Role FROM anggota WHERE Email = ? LIMIT 1"
    );
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $hasil = $stmt->get_result();

    if ($hasil->num_rows === 1) {
        $user = $hasil->fetch_assoc();

        if (password_verify($password, $user["Password"])) {
            $_SESSION["id_anggota"] = $user["id_anggota"];
            $_SESSION["nama"] = $user["Nama"];
            $_SESSION["email"] = $user["Email"];
            $_SESSION["role"] = strtolower($user["Role"]);

            if ($_SESSION["role"] === "admin") {
                header("Location: ../admin/dashboard_admin.php");
                exit;
            } else {
                header("Location: dashboard_siswa.php");
                exit;
            }
        } else {
            $pesan = "Email atau password salah!";
        }
    } else {
        $pesan = "Email atau password salah!";
    }

    $stmt->close();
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
                Silakan login untuk mengakses perpustakaan digital.
            </p>

            <?php if ($pesan !== ""): ?>
                <p style="color: red;">
                    <?= htmlspecialchars($pesan) ?>
                </p>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="form-group">
                    <label for="email">Email</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Masukkan email Anda"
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