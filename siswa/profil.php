<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

if (!isset($_SESSION["id_anggota"]) || strtolower($_SESSION["role"] ?? "") !== "siswa") {
    header("Location: login.php");
    exit;
}

$idAnggota = (int) $_SESSION["id_anggota"];
$flashMessage = "";
$flashType = "success";

// Helper untuk mengecek apakah kolom tertentu ada di tabel anggota
function anggotaHasColumn(mysqli $conn, string $columnName): bool
{
    $sql = "SHOW COLUMNS FROM `anggota` LIKE ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param("s", $columnName);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = ($res && $res->num_rows > 0);
    $stmt->close();
    return $exists;
}

// Ambil data anggota dari database jika tersedia
$dbMember = [];
$stmtAnggota = $conn->prepare("SELECT * FROM `anggota` WHERE `id_anggota` = ? LIMIT 1");
if ($stmtAnggota) {
    $stmtAnggota->bind_param("i", $idAnggota);
    $stmtAnggota->execute();
    $resAnggota = $stmtAnggota->get_result();
    if ($resAnggota && $row = $resAnggota->fetch_assoc()) {
        $dbMember = $row;
    }
    $stmtAnggota->close();
}

// Deteksi nama kolom umum pada tabel anggota
$colName = anggotaHasColumn($conn, "Nama") ? "Nama" : (anggotaHasColumn($conn, "nama") ? "nama" : null);
$colEmail = anggotaHasColumn($conn, "Email") ? "Email" : (anggotaHasColumn($conn, "email") ? "email" : null);
$colCode = anggotaHasColumn($conn, "NIS") ? "NIS" : (anggotaHasColumn($conn, "NIM") ? "NIM" : (anggotaHasColumn($conn, "No_Induk") ? "No_Induk" : null));
$colBio = anggotaHasColumn($conn, "Bio") ? "Bio" : (anggotaHasColumn($conn, "bio") ? "bio" : null);

// Proses update profil saat form disubmit
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $fullName = trim($_POST["fullName"] ?? "") ?: "Pengguna";
    $memberId = trim($_POST["memberId"] ?? "");
    $memberRole = trim($_POST["memberRole"] ?? "") ?: "Anggota Perpustakaan";
    $email = trim($_POST["email"] ?? "");
    $bio = trim($_POST["bio"] ?? "");

    // Simpan ke session agar perubahan langsung terasa di sesi aktif
    $_SESSION["nama"] = $fullName;
    $_SESSION["email"] = $email;
    $_SESSION["profil_custom"] = [
        "fullName" => $fullName,
        "memberId" => $memberId,
        "memberRole" => $memberRole,
        "email" => $email,
        "bio" => $bio,
    ];

    // Update ke tabel anggota jika kolom yang sesuai tersedia
    $updates = [];
    $types = "";
    $params = [];

    if ($colName !== null) {
        $updates[] = "`$colName` = ?";
        $types .= "s";
        $params[] = $fullName;
    }
    if ($colEmail !== null) {
        $updates[] = "`$colEmail` = ?";
        $types .= "s";
        $params[] = $email;
    }
    if ($colCode !== null && $memberId !== "") {
        $updates[] = "`$colCode` = ?";
        $types .= "s";
        $params[] = $memberId;
    }
    if ($colBio !== null) {
        $updates[] = "`$colBio` = ?";
        $types .= "s";
        $params[] = $bio;
    }

    if (!empty($updates)) {
        $sqlUpdate = "UPDATE `anggota` SET " . implode(", ", $updates) . " WHERE `id_anggota` = ?";
        $types .= "i";
        $params[] = $idAnggota;

        $stmtUpd = $conn->prepare($sqlUpdate);
        if ($stmtUpd) {
            $stmtUpd->bind_param($types, ...$params);
            if ($stmtUpd->execute()) {
                $flashMessage = "Profil berhasil diperbarui!";
                $flashType = "success";
            } else {
                $flashMessage = "Profil tersimpan di sesi, namun gagal memperbarui database.";
                $flashType = "warning";
            }
            $stmtUpd->close();
        }
    } else {
        $flashMessage = "Profil berhasil disimpan!";
        $flashType = "success";
    }

    // Refresh data anggota setelah update
    $stmtReload = $conn->prepare("SELECT * FROM `anggota` WHERE `id_anggota` = ? LIMIT 1");
    if ($stmtReload) {
        $stmtReload->bind_param("i", $idAnggota);
        $stmtReload->execute();
        $resReload = $stmtReload->get_result();
        if ($resReload && $rowReload = $resReload->fetch_assoc()) {
            $dbMember = $rowReload;
        }
        $stmtReload->close();
    }
}

$customSession = $_SESSION["profil_custom"] ?? [];

$profileData = [
    "fullName" => $customSession["fullName"]
        ?? ($colName && !empty($dbMember[$colName]) ? $dbMember[$colName] : ($_SESSION["nama"] ?? "Pengguna")),
    "memberId" => $customSession["memberId"]
        ?? ($colCode && !empty($dbMember[$colCode]) ? $dbMember[$colCode] : (string) $idAnggota),
    "memberRole" => $customSession["memberRole"] ?? "Anggota Perpustakaan",
    "email" => $customSession["email"]
        ?? ($colEmail && !empty($dbMember[$colEmail]) ? $dbMember[$colEmail] : ($_SESSION["email"] ?? "")),
    "bio" => $customSession["bio"]
        ?? ($colBio && isset($dbMember[$colBio]) ? $dbMember[$colBio] : "Senang membaca berbagai koleksi buku fiksi, teknologi, dan pengetahuan umum."),
];

// Hitung jumlah peminjaman aktif dan selesai milik siswa ini dari tabel peminjaman
$activeLoans = 0;
$returnedLoans = 0;

$stmtStats = $conn->prepare("
    SELECT
        SUM(CASE WHEN LOWER(TRIM(`Status`)) = 'dipinjam' THEN 1 ELSE 0 END) AS aktif,
        SUM(CASE WHEN LOWER(TRIM(`Status`)) = 'dikembalikan' THEN 1 ELSE 0 END) AS selesai
    FROM `peminjaman`
    WHERE `id_anggota` = ?
");
if ($stmtStats) {
    $stmtStats->bind_param("i", $idAnggota);
    $stmtStats->execute();
    $resStats = $stmtStats->get_result();
    if ($resStats && $rowStats = $resStats->fetch_assoc()) {
        $activeLoans = (int) ($rowStats["aktif"] ?? 0);
        $returnedLoans = (int) ($rowStats["selesai"] ?? 0);
    }
    $stmtStats->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Saya - BookSpace</title>
    <link rel="stylesheet" href="katalog_buku.css">
</head>
<body>

    <!-- SIDEBAR -->
    <aside class="sidebar">
        <h2 class="logo">📚 BookSpace</h2>
        <ul class="menu">
            <li><a href="dashboard_siswa.php">🏠 Dashboard</a></li>
            <li><a href="katalog_buku.php">📖 Katalog Buku</a></li>
            <li><a href="peminjaman.php">📚 Peminjaman</a></li>
            <li><a href="riwayat.php">📋 Riwayat</a></li>
            <li class="active"><a href="profil.php">👤 Profil Saya</a></li>
        </ul>
        <a href="logout.php" class="logout">🚪 Keluar</a>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="main-content">
        <header class="header">
            <h1>Profil Saya</h1>
            <p>Kelola informasi akun anggota perpustakaan BookSpace.</p>
        </header>

        <?php if ($flashMessage !== ""): ?>
            <div class="alert alert-<?= htmlspecialchars($flashType) ?>" style="margin-bottom: 16px; padding: 12px 16px; border-radius: 8px; background: #eef6ff; color: #1e3a5f;">
                <?= htmlspecialchars($flashMessage) ?>
            </div>
        <?php endif; ?>

        <section class="profile-layout">
            <!-- KARTU RINGKASAN PROFIL -->
            <div class="profile-card">
                <div class="profile-avatar">👤</div>
                <h2 id="displayName"><?= htmlspecialchars($profileData["fullName"]) ?></h2>
                <p id="displayRole" class="profile-role"><?= htmlspecialchars($profileData["memberRole"]) ?></p>
                <p id="displayId" class="profile-id">
                    <?= $profileData["memberId"] !== "" ? "ID Anggota: " . htmlspecialchars($profileData["memberId"]) : "ID Anggota: Belum diatur" ?>
                </p>
                <p id="displayBio" class="profile-bio">
                    <?= htmlspecialchars($profileData["bio"] !== "" ? $profileData["bio"] : "-") ?>
                </p>

                <div class="profile-mini-stats">
                    <div>
                        <strong id="profileActiveLoans"><?= $activeLoans ?></strong>
                        <span>Sedang Dipinjam</span>
                    </div>
                    <div>
                        <strong id="profileReturnedLoans"><?= $returnedLoans ?></strong>
                        <span>Selesai</span>
                    </div>
                </div>
            </div>

            <!-- FORM EDIT PROFIL -->
            <div class="profile-form-card">
                <h2>Ubah Informasi Profil</h2>
                <form id="profileForm" method="POST" action="profil.php">
                    <label for="fullName">Nama Lengkap</label>
                    <input
                        type="text"
                        id="fullName"
                        name="fullName"
                        value="<?= htmlspecialchars($profileData["fullName"]) ?>"
                        placeholder="Masukkan nama lengkap"
                        required
                    >

                    <label for="memberId">ID Anggota / NIM / NIS</label>
                    <input
                        type="text"
                        id="memberId"
                        name="memberId"
                        value="<?= htmlspecialchars($profileData["memberId"]) ?>"
                        placeholder="Contoh: 25076057"
                    >

                    <label for="memberRole">Status / Program</label>
                    <input
                        type="text"
                        id="memberRole"
                        name="memberRole"
                        value="<?= htmlspecialchars($profileData["memberRole"]) ?>"
                        placeholder="Contoh: Anggota Perpustakaan"
                    >

                    <label for="email">Email</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?= htmlspecialchars($profileData["email"]) ?>"
                        placeholder="nama@email.com"
                    >

                    <label for="bio">Bio Singkat</label>
                    <textarea
                        id="bio"
                        name="bio"
                        rows="3"
                        placeholder="Ceritakan minat bacamu..."
                    ><?= htmlspecialchars($profileData["bio"]) ?></textarea>

                    <button type="submit" class="borrow-button">
                        💾 Simpan Profil
                    </button>
                </form>
            </div>
        </section>
    </main>

</body>
</html>