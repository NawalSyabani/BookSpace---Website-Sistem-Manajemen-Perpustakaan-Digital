<?php
session_start();

// Cek apakah sudah login dan berperan sebagai admin
if (!isset($_SESSION["id_anggota"]) || strtolower($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../auth/index.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

$summary = [
    "total"        => 0,
    "dipinjam"     => 0,
    "dikembalikan" => 0,
    "terlambat"    => 0,
];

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

$monthlyCounts = [];
foreach ($monthsOrder as $mKey => $info) {
    $monthlyCounts[$mKey] = 0;
}

if ($tblRes = $conn->query("SHOW TABLES LIKE 'peminjaman'")) {
    if ($tblRes->num_rows > 0) {
        $cols = [];
        if ($colRes = $conn->query("SHOW COLUMNS FROM peminjaman")) {
            while ($c = $colRes->fetch_assoc()) {
                $cols[] = $c["Field"];
            }
            $colRes->free();
        }

        $statusCol = null;
        foreach (["Status", "status", "status_peminjaman"] as $cand) {
            if (in_array($cand, $cols, true)) {
                $statusCol = $cand;
                break;
            }
        }

        $dueCol = null;
        foreach (["Tanggal_Kembali", "tanggal_kembali", "Jatuh_Tempo", "jatuh_tempo", "Tenggat", "tenggat"] as $cand) {
            if (in_array($cand, $cols, true)) {
                $dueCol = $cand;
                break;
            }
        }

        $borrowCol = null;
        foreach (["Tanggal_Peminjaman", "tanggal_peminjaman", "Tanggal_Pinjam", "tanggal_pinjam"] as $cand) {
            if (in_array($cand, $cols, true)) {
                $borrowCol = $cand;
                break;
            }
        }

        if ($statusCol !== null) {
            $isReturnedExpr = "LOWER(TRIM(`{$statusCol}`)) IN ('dikembalikan', 'kembali', 'selesai')";
            $isLateExpr = ($dueCol !== null)
                ? "NOT ({$isReturnedExpr}) AND `{$dueCol}` IS NOT NULL AND `{$dueCol}` < CURDATE()"
                : "0";
            $isActiveOnTimeExpr = ($dueCol !== null)
                ? "NOT ({$isReturnedExpr}) AND NOT ({$isLateExpr})"
                : "NOT ({$isReturnedExpr})";

            $sql = "SELECT
                        COUNT(*) AS total_baris,
                        SUM(CASE WHEN {$isActiveOnTimeExpr} THEN 1 ELSE 0 END) AS jml_pinjam,
                        SUM(CASE WHEN {$isReturnedExpr} THEN 1 ELSE 0 END) AS jml_kembali,
                        SUM(CASE WHEN {$isLateExpr} THEN 1 ELSE 0 END) AS jml_terlambat
                    FROM peminjaman";

            if ($qRes = $conn->query($sql)) {
                if ($row = $qRes->fetch_assoc()) {
                    $summary["total"] = (int) ($row["total_baris"] ?? 0);
                    $summary["dipinjam"] = (int) ($row["jml_pinjam"] ?? 0);
                    $summary["dikembalikan"] = (int) ($row["jml_kembali"] ?? 0);
                    $summary["terlambat"] = (int) ($row["jml_terlambat"] ?? 0);
                }
                $qRes->free();
            }
        }

        if ($borrowCol !== null) {
            $sqlMonth = "SELECT DATE_FORMAT(`{$borrowCol}`, '%m') AS bln, COUNT(*) AS jml
                         FROM peminjaman
                         WHERE `{$borrowCol}` IS NOT NULL
                         GROUP BY DATE_FORMAT(`{$borrowCol}`, '%m')";
            if ($mRes = $conn->query($sqlMonth)) {
                while ($mRow = $mRes->fetch_assoc()) {
                    $blnCode = (string) ($mRow["bln"] ?? "");
                    if (array_key_exists($blnCode, $monthlyCounts)) {
                        $monthlyCounts[$blnCode] = (int) ($mRow["jml"] ?? 0);
                    }
                }
                $mRes->free();
            }
        }
    }
    $tblRes->free();
}

$maxMonthVal = max($monthlyCounts);
$barItems = [];
foreach ($monthsOrder as $mKey => $info) {
    $countVal = $monthlyCounts[$mKey];
    $heightPct = ($maxMonthVal > 0) ? (int) round(($countVal / $maxMonthVal) * 100) : 0;
    $barItems[] = [
        "key"    => $mKey,
        "label"  => $info["label"],
        "color"  => $info["color"],
        "count"  => $countVal,
        "height" => $heightPct,
    ];
}

// Hitung persentase & gradien diagram lingkaran status peminjaman
$totalStatus = $summary["dipinjam"] + $summary["dikembalikan"] + $summary["terlambat"];
$pctDipinjam = 0.0;
$pctDikembalikan = 0.0;
$pctTerlambat = 0.0;

if ($totalStatus > 0) {
    $pctDipinjam = ($summary["dipinjam"] / $totalStatus) * 100;
    $pctDikembalikan = ($summary["dikembalikan"] / $totalStatus) * 100;
    $pctTerlambat = max(0.0, 100.0 - $pctDipinjam - $pctDikembalikan);

    $stop1 = number_format($pctDipinjam, 1, ".", "");
    $stop2 = number_format($pctDipinjam + $pctDikembalikan, 1, ".", "");
    $statusPieStyle = "background: conic-gradient(#f0ad4e 0% {$stop1}%, #285943 {$stop1}% {$stop2}%, #c63b3b {$stop2}% 100%);";
} else {
    $statusPieStyle = "background: #e5e7eb;";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan - BookSpace</title>
    <link rel="stylesheet" href="laporan.css">
</head>
<body>

    <div class="container">

        <!-- Sidebar Admin -->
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

        <!-- Konten Utama -->
        <main class="main-content">

            <h1>Laporan</h1>

            <section class="report-container">

                <!-- Diagram Batang -->
                <div class="chart-box">
                    <h2>Statistik Peminjaman</h2>
                    <p>Jumlah peminjaman buku setiap bulan (dari database)</p>

                    <div class="bar-chart">
                        <?php foreach ($barItems as $item): ?>
                            <div class="bar-item">
                                <small class="bar-count"><?= (int) $item["count"] ?></small>
                                <div class="bar" style="height: <?= (int) $item["height"] ?>%; background-color: <?= htmlspecialchars($item["color"]) ?>;"></div>
                                <span><?= htmlspecialchars($item["label"]) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Diagram Lingkaran Status -->
                <div class="chart-box">
                    <h2>Status Peminjaman</h2>
                    <p>Perbandingan status peminjaman buku (Total: <strong><?= (int) $totalStatus ?></strong>)</p>

                    <div class="pie-chart pie-status" id="statusPieChart" style="<?= htmlspecialchars($statusPieStyle) ?>"></div>

                    <div class="chart-legend">
                        <span>
                            <i class="dot s-dipinjam"></i>
                            Dipinjam (<strong id="countDipinjam"><?= (int) $summary["dipinjam"] ?></strong> • <strong><?= number_format($pctDipinjam, 0) ?>%</strong>)
                        </span>
                        <span>
                            <i class="dot s-dikembalikan"></i>
                            Dikembalikan (<strong id="countDikembalikan"><?= (int) $summary["dikembalikan"] ?></strong> • <strong><?= number_format($pctDikembalikan, 0) ?>%</strong>)
                        </span>
                        <span>
                            <i class="dot s-terlambat"></i>
                            Terlambat (<strong id="countTerlambat"><?= (int) $summary["terlambat"] ?></strong> • <strong><?= number_format($pctTerlambat, 0) ?>%</strong>)
                        </span>
                    </div>
                </div>

            </section>

        </main>
    </div>

</body>
</html>