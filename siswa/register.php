
<?php
session_start();

require_once __DIR__ . "/../config/koneksi.php";

$pesan = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nama = trim($_POST["nama"]);
    $email = trim($_POST["email"]);
    $username = trim($_POST["username"]);
    $password = $_POST["password"];
    $konfirmasi = $_POST["konfirmasi"];

    // Memeriksa kesamaan password
    if ($password !== $konfirmasi) {
        $pesan = "Password dan konfirmasi password tidak sama!";
    } else {

        // Memeriksa apakah email sudah terdaftar
        $cek = $conn->prepare(
            "SELECT id_anggota FROM anggota WHERE Email = ?"
        );

        $cek->bind_param("s", $email);
        $cek->execute();
        $hasil = $cek->get_result();

        if ($hasil->num_rows > 0) {
            $pesan = "Email sudah terdaftar!";
        } else {

            // Mengenkripsi password
            $password_hash = password_hash($password, PASSWORD_DEFAULT);

            // Menyimpan anggota baru
            $stmt = $conn->prepare(
                "INSERT INTO anggota (Nama, Email, Username, Password, Role)
                 VALUES (?, ?, ?, ?, 'siswa')"
            );

            $stmt->bind_param(
                "ssss",
                $nama,
                $email,
                $username,
                $password_hash
            );

            if ($stmt->execute()) {
                echo "<script>
                    alert('Akun berhasil dibuat! Silakan login.');
                    window.location.href = 'index.php';
                </script>";
                exit;
            } else {
                $pesan = "Pendaftaran gagal. Silakan coba lagi.";
            }

            $stmt->close();
        }

        $cek->close();
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Register - BookSpace</title>

    <link rel="stylesheet" href="register.css">
</head>

<body>
    <div class="login-container">

        <div class="login-card register-card">

            <div class="logo">
                <span class="logo-icon">📚</span>
                <h1>BookSpace</h1>
            </div>

            <h2>Buat Akun Baru</h2>

            <p class="subtitle">
                Daftarkan diri Anda untuk menikmati layanan
                perpustakaan digital BookSpace.
            </p>

            <?php if ($pesan !== ""): ?>
                <p style="color: red;">
                    <?= htmlspecialchars($pesan) ?>
                </p>
            <?php endif; ?>

            <form id="registerForm" method="POST" action="">

                <div class="form-group">
                    <label for="nama">Nama Lengkap</label>
                    <input
                        type="text"
                        id="nama"
                        name="nama"
                        placeholder="Masukkan nama lengkap"
                        required>
                </div>

                <div class="form-group">
                    <label for="email">Email</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Masukkan email"
                        required>
                </div>

                <div class="form-group">
                    <label for="username">Username</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Buat username"
                        required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Buat password"
                        minlength="8"
                        required>
                </div>

                <div class="form-group">
                    <label for="konfirmasi">Konfirmasi Password</label>
                    <input
                        type="password"
                        id="konfirmasi"
                        name="konfirmasi"
                        placeholder="Ulangi password"
                        minlength="8"
                        required>
                </div>

                <button type="submit">Daftar Sekarang</button>

            </form>

            <p class="register-text">
                Sudah memiliki akun?
                <a href="index.php">Login</a>
            </p>

            <div class="footer">
                <p>BookSpace Digital Library</p>
            </div>

        </div>
    </div>
</body>

</html>