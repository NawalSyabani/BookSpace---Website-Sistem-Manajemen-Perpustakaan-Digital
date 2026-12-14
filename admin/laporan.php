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
    "05" => "Mei",
    "06" => "Juni",
    "07" => "Juli",
    "08" => "Agustus",
    "09" => "September",
    "10" => "Oktober",
];

$monthlyCounts = [];
foreach ($monthsOrder as $mKey => $mLabel) {
    $monthlyCounts[$mKey] = 0;
}

// Cek apakah tabel 'peminjaman' ada dan ambil data langsung dari database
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
            $sql = "SELECT
                        COUNT(*) AS total_baris,
                        SUM(CASE WHEN LOWER(TRIM({$statusCol})) IN ('dikembalikan', 'kembali', 'selesai') THEN 1 ELSE 0 END) AS jml_kembali,
                        SUM(CASE WHEN LOWER(TRIM({$statusCol})) NOT IN ('dikembalikan', 'kembali', 'selesai') THEN 1 ELSE 0 END) AS jml_pinjam";

            if ($dueCol !== null) {
                $sql .= ", SUM(CASE WHEN LOWER(TRIM({$statusCol})) NOT IN ('dikembalikan', 'kembali', 'selesai') AND {$dueCol} IS NOT NULL AND {$dueCol} < CURDATE() THEN 1 ELSE 0 END) AS jml_terlambat";
            } else {
                $sql .= ", 0 AS jml_terlambat";
            }

            $sql .= " FROM peminjaman";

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

        // Hitung jumlah peminjaman per bulan jika kolom tanggal pinjam tersedia
        if ($borrowCol !== null) {
            $sqlMonth = "SELECT DATE_FORMAT({$borrowCol}, '%m') AS bln, COUNT(*) AS jml
                         FROM peminjaman
                         WHERE {$borrowCol} IS NOT NULL
                         GROUP BY DATE_FORMAT({$borrowCol}, '%m')";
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
foreach ($monthsOrder as $mKey => $mLabel) {
    $countVal = $monthlyCounts[$mKey];
    $heightPct = ($maxMonthVal > 0) ? (int) round(($countVal / $maxMonthVal) * 100) : 0;
    $barItems[] = [
        "label"  => $mLabel,
        "count"  => $countVal,
        "height" => $heightPct,
    ];
}

// Hitung gradien diagram lingkaran status di PHP agar langsung akurat tanpa localStorage
$totalStatus = $summary["dipinjam"] + $summary["dikembalikan"] + $summary["terlambat"];
if ($totalStatus > 0) {
    $pDipinjam = ($summary["dipinjam"] / $totalStatus) * 100;
    $pDikembalikan = ($summary["dikembalikan"] / $totalStatus) * 100;
    $stop1 = number_format($pDipinjam, 1, ".", "");
    $stop2 = number_format($pDipinjam + $pDikembalikan, 1, ".", "");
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
                                <div class="bar" style="height: <?= (int) $item["height"] ?>%;">
                                    <small><?= (int) $item["count"] ?></small>
                                </div>
                                <span><?= htmlspecialchars($item["label"]) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Diagram Lingkaran 1 -->
                <div class="chart-box">
                    <h2>Status Peminjaman Berdasarkan Bulan</h2>
                    <p>Rekap jumlah transaksi per bulan</p>

                    <div class="pie-chart pie-month"></div>

                    <div class="chart-legend">
                        <?php foreach ($barItems as $item): ?>
                            <span>
                                <i class="dot m-<?= strtolower(htmlspecialchars($item["label"])) ?>"></i>
                                <?= htmlspecialchars($item["label"]) ?> (<strong><?= (int) $item["count"] ?></strong>)
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Diagram Lingkaran 2 -->
                <div class="chart-box">
                    <h2>Status Peminjaman</h2>
                    <p>Perbandingan status peminjaman buku</p>

                    <div class="pie-chart pie-status" id="statusPieChart" style="<?= htmlspecialchars($statusPieStyle) ?>"></div>

                    <div class="chart-legend">
                        <span><i class="dot s-dipinjam"></i>Dipinjam (<strong id="countDipinjam"><?= (int) $summary["dipinjam"] ?></strong>)</span>
                        <span><i class="dot s-dikembalikan"></i>Dikembalikan (<strong id="countDikembalikan"><?= (int) $summary["dikembalikan"] ?></strong>)</span>
                        <span><i class="dot s-terlambat"></i>Terlambat (<strong id="countTerlambat"><?= (int) $summary["terlambat"] ?></strong>)</span>
                    </div>
                </div>

            </section>

        </main>
    </div>

</body>
</html>