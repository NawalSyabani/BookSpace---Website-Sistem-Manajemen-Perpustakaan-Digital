<?php
session_start();

if (!isset($_SESSION["id_anggota"]) || strtolower((string) ($_SESSION["role"] ?? "")) !== "admin") {
    header("Location: ../auth/index.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";
$conn->set_charset("utf8mb4");

function eDash($val): string {
    return htmlspecialchars((string) $val, ENT_QUOTES, "UTF-8");
}

function scalarInt(mysqli $conn, string $sql): int {
    $res = $conn->query($sql);
    if (!$res) {
        return 0;
    }
    $row = $res->fetch_assoc();
    $res->free();
    return (int) ($row["c"] ?? 0);
}

$namaAdmin = $_SESSION["nama"] ?? "Admin";

$totalBooks   = scalarInt($conn, "SELECT COUNT(*) AS c FROM `buku`");
$totalMembers = scalarInt($conn, "SELECT COUNT(*) AS c FROM `anggota`");
$activeLoans  = scalarInt($conn, "SELECT COUNT(*) AS c FROM `peminjaman` WHERE LOWER(TRIM(`Status`)) = 'dipinjam'");
$lateLoans    = scalarInt(
    $conn,
    "SELECT COUNT(*) AS c FROM `peminjaman`
     WHERE LOWER(TRIM(`Status`)) NOT IN ('dikembalikan', 'kembali', 'selesai')
       AND (LOWER(TRIM(`Status`)) = 'terlambat' OR (`Tanggal_Kembali` IS NOT NULL AND `Tanggal_Kembali` < CURDATE()))"
);

$monthlyCounts = array_fill(1, 12, 0);
$resMonth = $conn->query(
    "SELECT MONTH(`Tanggal_Peminjaman`) AS bln, COUNT(*) AS jml
     FROM `peminjaman`
     WHERE `Tanggal_Peminjaman` IS NOT NULL
     GROUP BY MONTH(`Tanggal_Peminjaman`)"
);
if ($resMonth) {
    while ($r = $resMonth->fetch_assoc()) {
        $m = (int) ($r["bln"] ?? 0);
        if ($m >= 1 && $m <= 12) {
            $monthlyCounts[$m] = (int) ($r["jml"] ?? 0);
        }
    }
    $resMonth->free();
}

$maxMonth = max($monthlyCounts);
$monthLabels = [
    1 => "Jan", 2 => "Feb", 3 => "Mar", 4 => "Apr", 5 => "Mei", 6 => "Jun",
    7 => "Jul", 8 => "Agu", 9 => "Sep", 10 => "Okt", 11 => "Nov", 12 => "Des",
];

$activities = [];
$resAct = $conn->query(
    "SELECT p.`Status`, p.`Tanggal_Peminjaman`, a.`Nama`, b.`Judul_Buku`
     FROM `peminjaman` p
     LEFT JOIN `anggota` a ON p.`id_anggota` = a.`id_anggota`
     LEFT JOIN `buku` b ON p.`id_buku` = b.`id_buku`
     ORDER BY p.`id_peminjaman` DESC
     LIMIT 5"
);
if ($resAct) {
    while ($row = $resAct->fetch_assoc()) {
        $activities[] = $row;
    }
    $resAct->free();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - BookSpace</title>
    <link rel="stylesheet" href="dashboard_admin.css">
    <style>
        .chart-placeholder { display: flex !important; align-items: flex-end !important; gap: 8px; height: 210px; padding: 14px; background: #fff; border-radius: 10px; }
        .chart-placeholder .bar { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; background: none !important; }
        .bar-fill { width: 100%; max-width: 34px; background: #2e6f56; border-radius: 6px 6px 0 0; }
        .bar small { margin-bottom: 4px; font-weight: 700; color: #1f2937; }
        .bar span { margin-top: 6px; font-size: 12px; color: #374151; }
        .card a { color: inherit; text-decoration: none; }
    </style>
</head>
<body>
<div class="container">
    <aside class="sidebar">
        <h2>BookSpace</h2>
        <nav>
            <a href="dashboard_admin.php" class="active">Dashboard</a>
            <a href="data_buku.php">Buku</a>
            <a href="data_anggota.php">Anggota</a>
            <a href="peminjaman.php">Status Peminjaman</a>
            <a href="laporan.php">Laporan</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </aside>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1>Dashboard Admin</h1>
                <p>Selamat datang, <strong><?= eDash($namaAdmin) ?></strong>, di halaman Admin BookSpace.</p>
            </div>
            <div class="quick-actions">
                <a href="data_buku.php" class="btn-primary">+ Kelola Buku</a>
                <a href="peminjaman.php" class="btn-secondary">Cek Peminjaman</a>
            </div>
        </div>

        <section class="summary">
            <div class="card"><a href="data_buku.php"><h3>Total Buku</h3><p><?= $totalBooks ?></p></a></div>
            <div class="card"><a href="data_anggota.php"><h3>Anggota</h3><p><?= $totalMembers ?></p></a></div>
            <div class="card"><a href="peminjaman.php?status=Dipinjam"><h3>Peminjaman</h3><p><?= $activeLoans ?></p></a></div>
            <div class="card"><a href="peminjaman.php?status=Terlambat"><h3>Terlambat</h3><p><?= $lateLoans ?></p></a></div>
        </section>

        <section class="statistics">
            <h2>Statistik Peminjaman (Bulanan)</h2>
            <div class="chart-placeholder" id="monthlyChart">
                <?php foreach ($monthLabels as $m => $label):
                    $cnt = $monthlyCounts[$m];
                    $pct = $maxMonth > 0 ? (int) round(($cnt / $maxMonth) * 100) : 0;
                ?>
                    <div class="bar">
                        <small><?= $cnt ?></small>
                        <div class="bar-fill" style="height: <?= $cnt > 0 ? max($pct, 12) : 2 ?>%;"></div>
                        <span><?= eDash($label) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="activities">
            <h2>Aktivitas Terbaru</h2>
            <ul id="activityList">
                <?php if (count($activities) > 0): ?>
                    <?php foreach ($activities as $act): ?>
                        <li>
                            <strong><?= eDash($act["Nama"] ?? "Anggota") ?></strong>
                            — <?= eDash($act["Status"] ?? "-") ?>
                            "<strong><?= eDash($act["Judul_Buku"] ?? "Buku") ?></strong>"
                            (<?= eDash($act["Tanggal_Peminjaman"] ?? "-") ?>)
                        </li>
                    <?php endforeach; ?>
                <?php else: ?>
                    <li>Belum ada aktivitas peminjaman di database.</li>
                <?php endif; ?>
            </ul>
        </section>
    </main>
</div>
</body>
</html>
