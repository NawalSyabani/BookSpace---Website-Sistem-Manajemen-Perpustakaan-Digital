<?php
session_start();

if (!isset($_SESSION["id_anggota"]) || strtolower((string) ($_SESSION["role"] ?? "")) !== "admin") {
    header("Location: ../auth/index.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";
$conn->set_charset("utf8mb4");

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function ePinjam($val): string {
    return htmlspecialchars((string) $val, ENT_QUOTES, "UTF-8");
}

function tglIndoPinjam($tgl): string {
    if (!$tgl) {
        return "-";
    }
    $ts = strtotime((string) $tgl);
    return $ts ? date("d-m-Y", $ts) : ePinjam($tgl);
}

$daftarStatus = ["Semua", "Dipinjam", "Dikembalikan", "Terlambat"];

function redirectPinjam(string $filter, string $msg, string $type): void {
    $_SESSION["flash_pinjam_pesan"] = $msg;
    $_SESSION["flash_pinjam_tipe"]  = $type;
    header("Location: peminjaman.php?status=" . urlencode($filter));
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = (string) ($_POST["csrf_token"] ?? "");
    $filterPost = trim((string) ($_POST["filter"] ?? "Semua"));
    if (!in_array($filterPost, $daftarStatus, true)) {
        $filterPost = "Semua";
    }

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        redirectPinjam($filterPost, "Token keamanan tidak valid.", "error");
    }

    $idPinjam = (int) ($_POST["id_peminjaman"] ?? 0);
    $statusBaru = trim((string) ($_POST["status"] ?? ""));
    if ($idPinjam <= 0 || !in_array($statusBaru, ["Dipinjam", "Dikembalikan", "Terlambat"], true)) {
        redirectPinjam($filterPost, "Data perubahan status tidak valid.", "error");
    }

    $stmt = $conn->prepare("UPDATE `peminjaman` SET `Status` = ? WHERE `id_peminjaman` = ?");
    if (!$stmt) {
        redirectPinjam($filterPost, "Gagal menyiapkan update status.", "error");
    }
    $stmt->bind_param("si", $statusBaru, $idPinjam);
    $ok = $stmt->execute();
    $stmt->close();

    if ($ok) {
        redirectPinjam($filterPost, "Status peminjaman berhasil diperbarui.", "success");
    }
    redirectPinjam($filterPost, "Gagal memperbarui status peminjaman.", "error");
}

$pesan = $_SESSION["flash_pinjam_pesan"] ?? "";
$tipePesan = $_SESSION["flash_pinjam_tipe"] ?? "success";
unset($_SESSION["flash_pinjam_pesan"], $_SESSION["flash_pinjam_tipe"]);

$filter = trim((string) ($_GET["status"] ?? "Semua"));
if (!in_array($filter, $daftarStatus, true)) {
    $filter = "Semua";
}

$rows = [];
$sqlBase = "
    SELECT p.`id_peminjaman`, p.`Tanggal_Peminjaman`, p.`Tanggal_Kembali`, p.`Status`,
           b.`Judul_Buku`, a.`Nama` AS nama_peminjam
    FROM `peminjaman` p
    LEFT JOIN `buku` b ON p.`id_buku` = b.`id_buku`
    LEFT JOIN `anggota` a ON p.`id_anggota` = a.`id_anggota`
";

if ($filter !== "Semua") {
    $stmt = $conn->prepare($sqlBase . " WHERE LOWER(TRIM(p.`Status`)) = LOWER(?) ORDER BY p.`id_peminjaman` DESC");
    if ($stmt) {
        $stmt->bind_param("s", $filter);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && $r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $stmt->close();
    }
} else {
    $res = $conn->query($sqlBase . " ORDER BY p.`id_peminjaman` DESC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $res->free();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Status Peminjaman - BookSpace</title>
    <link rel="stylesheet" href="peminjaman.css">
</head>
<body>
<div class="container">
    <aside class="sidebar">
        <h2>BookSpace</h2>
        <nav>
            <a href="dashboard_admin.php">Dashboard</a>
            <a href="data_buku.php">Buku</a>
            <a href="data_anggota.php">Anggota</a>
            <a href="peminjaman.php" class="active">Status Peminjaman</a>
            <a href="laporan.php">Laporan</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </aside>

    <main class="main-content">
        <h1>Status Peminjaman</h1>

        <?php if ($pesan !== ""): ?>
            <p style="padding:12px;margin:12px 0;border-radius:8px;<?= $tipePesan === 'error' ? 'background:#fee2e2;color:#991b1b;' : 'background:#dcfce7;color:#166534;' ?>">
                <?= ePinjam($pesan) ?>
            </p>
        <?php endif; ?>

        <div class="status-menu" id="statusMenu">
            <?php foreach ($daftarStatus as $st): ?>
                <a href="peminjaman.php?status=<?= urlencode($st) ?>" class="<?= $filter === $st ? 'active' : '' ?>"><?= ePinjam($st) ?></a>
            <?php endforeach; ?>
        </div>

        <section class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Buku &amp; Peminjam</th>
                        <th>Tanggal Pinjam</th>
                        <th>Kembali</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (count($rows) > 0): ?>
                    <?php foreach ($rows as $p): $stNow = trim((string) ($p["Status"] ?? "")); ?>
                        <tr>
                            <td>
                                <strong><?= ePinjam($p["Judul_Buku"] ?? "-") ?></strong>
                                <span><?= ePinjam($p["nama_peminjam"] ?? "-") ?></span>
                            </td>
                            <td><?= tglIndoPinjam($p["Tanggal_Peminjaman"] ?? null) ?></td>
                            <td><?= tglIndoPinjam($p["Tanggal_Kembali"] ?? null) ?></td>
                            <td><span class="status-<?= strtolower(ePinjam($stNow)) ?>"><?= ePinjam($stNow) ?></span></td>
                            <td>
                                <form method="POST" action="peminjaman.php">
                                    <input type="hidden" name="csrf_token" value="<?= ePinjam($_SESSION["csrf_token"]) ?>">
                                    <input type="hidden" name="id_peminjaman" value="<?= (int) $p["id_peminjaman"] ?>">
                                    <input type="hidden" name="filter" value="<?= ePinjam($filter) ?>">
                                    <select name="status" required>
                                        <option value="Dipinjam" <?= strcasecmp($stNow, "Dipinjam") === 0 ? "selected" : "" ?>>Dipinjam</option>
                                        <option value="Dikembalikan" <?= strcasecmp($stNow, "Dikembalikan") === 0 ? "selected" : "" ?>>Dikembalikan</option>
                                        <option value="Terlambat" <?= strcasecmp($stNow, "Terlambat") === 0 ? "selected" : "" ?>>Terlambat</option>
                                    </select>
                                    <button type="submit">Simpan</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="5" style="text-align:center;padding:20px;">Belum ada data peminjaman.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </section>
    </main>
</div>
</body>
</html>
