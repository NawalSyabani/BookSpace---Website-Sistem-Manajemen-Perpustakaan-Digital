<?php
session_start();

if (!isset($_SESSION["id_anggota"]) || strtolower((string) ($_SESSION["role"] ?? "")) !== "admin") {
    header("Location: ../auth/index.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";
$conn->set_charset("utf8mb4");

function eLap($val): string {
    return htmlspecialchars((string) $val, ENT_QUOTES, "UTF-8");
}

$monthsOrder = [
    "01" => ["label" => "Januari",   "color" => "#4e79a7"],
    "02" => ["label" => "Februari",  "color" => "#f28e2b"],
    "03" => ["label" => "Maret",     "color" => "#e15759"],
    "04" => ["label" => "April",     "color" => "#76b7b2"],
    "05" => ["label" => "Mei",       "color" => "#59a14f"],
    "06" => ["label" => "Juni",      "color" => "#edc948"],
    "07" => ["label" => "Juli",      "color" => "#b07aa1"],
    "08" => ["label" => "Agustus",   "color" => "#ff9da7"],
    "09" => ["label" => "September", "color" => "#9c755f"],
    "10" => ["label" => "Oktober",   "color" => "#bab0ac"],
    "11" => ["label" => "November",  "color" => "#2b5c8f"],
    "12" => ["label" => "Desember",  "color" => "#285943"],
];

$monthlyCounts = array_fill_keys(array_keys($monthsOrder), 0);
$tahunTersedia = [];
$tahunDipilih = (isset($_GET["tahun"]) && preg_match('/^\d{4}$/', (string) $_GET["tahun"]))
    ? (string) $_GET["tahun"]
    : "semua";

if ($qThn = $conn->query("SELECT DISTINCT YEAR(`Tanggal_Peminjaman`) AS thn FROM `peminjaman` WHERE `Tanggal_Peminjaman` IS NOT NULL ORDER BY thn DESC")) {
    while ($r = $qThn->fetch_assoc()) {
        if (!empty($r["thn"])) {
            $tahunTersedia[] = (string) $r["thn"];
        }
    }
    $qThn->free();
}

$where = ($tahunDipilih !== "semua") ? " WHERE YEAR(`Tanggal_Peminjaman`) = " . (int) $tahunDipilih : "";
$summary = ["dipinjam" => 0, "dikembalikan" => 0, "terlambat" => 0];

$sqlSum = "
    SELECT
        SUM(CASE WHEN LOWER(TRIM(`Status`)) IN ('dikembalikan','kembali','selesai') THEN 1 ELSE 0 END) AS kembali,
        SUM(CASE WHEN LOWER(TRIM(`Status`)) NOT IN ('dikembalikan','kembali','selesai')
                  AND (LOWER(TRIM(`Status`)) = 'terlambat' OR (`Tanggal_Kembali` IS NOT NULL AND `Tanggal_Kembali` < CURDATE())) THEN 1 ELSE 0 END) AS telat,
        SUM(CASE WHEN LOWER(TRIM(`Status`)) NOT IN ('dikembalikan','kembali','selesai')
                  AND LOWER(TRIM(`Status`)) != 'terlambat'
                  AND (`Tanggal_Kembali` IS NULL OR `Tanggal_Kembali` >= CURDATE()) THEN 1 ELSE 0 END) AS aktif
    FROM `peminjaman`{$where}
";
if ($qSum = $conn->query($sqlSum)) {
    if ($r = $qSum->fetch_assoc()) {
        $summary["dipinjam"]     = (int) ($r["aktif"] ?? 0);
        $summary["dikembalikan"] = (int) ($r["kembali"] ?? 0);
        $summary["terlambat"]    = (int) ($r["telat"] ?? 0);
    }
    $qSum->free();
}

$sqlM = "SELECT DATE_FORMAT(`Tanggal_Peminjaman`, '%m') AS bln, COUNT(*) AS jml FROM `peminjaman`"
    . ($where !== "" ? $where . " AND `Tanggal_Peminjaman` IS NOT NULL" : " WHERE `Tanggal_Peminjaman` IS NOT NULL")
    . " GROUP BY DATE_FORMAT(`Tanggal_Peminjaman`, '%m')";
if ($qM = $conn->query($sqlM)) {
    while ($r = $qM->fetch_assoc()) {
        $b = (string) ($r["bln"] ?? "");
        if (isset($monthlyCounts[$b])) {
            $monthlyCounts[$b] = (int) ($r["jml"] ?? 0);
        }
    }
    $qM->free();
}

$maxM = max($monthlyCounts);
$totalStatus = array_sum($summary);
$pctD = $totalStatus > 0 ? ($summary["dipinjam"] / $totalStatus) * 100 : 0;
$pctK = $totalStatus > 0 ? ($summary["dikembalikan"] / $totalStatus) * 100 : 0;
$pctT = $totalStatus > 0 ? max(0.0, 100.0 - $pctD - $pctK) : 0;

if ($totalStatus > 0) {
    $s1 = number_format($pctD, 1, ".", "");
    $s2 = number_format($pctD + $pctK, 1, ".", "");
    $pieStyle = "background: conic-gradient(#f0ad4e 0% {$s1}%, #285943 {$s1}% {$s2}%, #c63b3b {$s2}% 100%);";
} else {
    $pieStyle = "background: #e5e7eb;";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan - BookSpace</title>
    <link rel="stylesheet" href="laporan.css">
    <style>
        .bar-chart { display: flex !important; align-items: flex-end !important; gap: 8px; height: 220px; padding: 12px 0; }
        .bar-item { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; }
        .bar-item .bar { width: 100%; max-width: 34px; border-radius: 6px 6px 0 0; min-height: 4px; }
    </style>
</head>
<body>
<div class="container">
    <aside class="sidebar">
        <h2>BookSpace</h2>
        <nav>
            <a href="dashboard_admin.php">Dashboard</a>
            <a href="data_buku.php">Buku</a>
            <a href="data_anggota.php">Anggota</a>
            <a href="peminjaman.php">Status Peminjaman</a>
            <a href="laporan.php" class="active">Laporan</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </aside>

    <main class="main-content">
        <h1>Laporan</h1>

        <form method="GET" action="laporan.php" style="margin-bottom:16px;display:flex;gap:8px;align-items:center;">
            <label for="tahun">Tahun:</label>
            <select name="tahun" id="tahun" onchange="this.form.submit()">
                <option value="semua" <?= $tahunDipilih === "semua" ? "selected" : "" ?>>Semua Tahun</option>
                <?php foreach ($tahunTersedia as $thn): ?>
                    <option value="<?= eLap($thn) ?>" <?= $tahunDipilih === $thn ? "selected" : "" ?>><?= eLap($thn) ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <section class="report-container">
            <div class="chart-box">
                <h2>Statistik Peminjaman</h2>
                <p>Jumlah peminjaman buku setiap bulan (dari database)</p>
                <div class="bar-chart">
                    <?php foreach ($monthsOrder as $key => $info):
                        $c = $monthlyCounts[$key];
                        $h = $maxM > 0 ? (int) round(($c / $maxM) * 100) : 0;
                    ?>
                        <div class="bar-item">
                            <small class="bar-count"><?= $c ?></small>
                            <div class="bar" style="height: <?= $c > 0 ? max($h, 12) : 2 ?>%; background-color: <?= eLap($info["color"]) ?>;"></div>
                            <span><?= eLap($info["label"]) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="chart-box">
                <h2>Status Peminjaman</h2>
                <p>Perbandingan status peminjaman buku (Total: <strong><?= $totalStatus ?></strong>)</p>
                <div class="pie-chart pie-status" style="<?= eLap($pieStyle) ?>"></div>
                <div class="chart-legend">
                    <span><i class="dot s-dipinjam"></i> Dipinjam (<strong><?= $summary["dipinjam"] ?></strong> • <strong><?= number_format($pctD, 0) ?>%</strong>)</span>
                    <span><i class="dot s-dikembalikan"></i> Dikembalikan (<strong><?= $summary["dikembalikan"] ?></strong> • <strong><?= number_format($pctK, 0) ?>%</strong>)</span>
                    <span><i class="dot s-terlambat"></i> Terlambat (<strong><?= $summary["terlambat"] ?></strong> • <strong><?= number_format($pctT, 0) ?>%</strong>)</span>
                </div>
            </div>
        </section>
    </main>
</div>
</body>
</html>
