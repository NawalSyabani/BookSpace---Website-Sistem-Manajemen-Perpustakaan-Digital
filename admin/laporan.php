<?php
session_start();

// Cek apakah sudah login dan berperan sebagai admin
if (!isset($_SESSION["id_anggota"]) || strtolower($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../auth/index.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

$dbCounts = [
    "hasData"      => false,
    "dipinjam"     => 0,
    "dikembalikan" => 0,
    "terlambat"    => 0
];

// Cek apakah tabel 'peminjaman' ada dan ambil ringkasan status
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

        if ($statusCol !== null) {
            $sql = "SELECT
                        SUM(CASE WHEN LOWER({$statusCol}) IN ('dikembalikan', 'kembali', 'selesai') THEN 1 ELSE 0 END) AS jml_kembali,
                        SUM(CASE WHEN LOWER({$statusCol}) NOT IN ('dikembalikan', 'kembali', 'selesai') THEN 1 ELSE 0 END) AS jml_pinjam";

            if ($dueCol !== null) {
                $sql .= ", SUM(CASE WHEN LOWER({$statusCol}) NOT IN ('dikembalikan', 'kembali', 'selesai') AND {$dueCol} IS NOT NULL AND {$dueCol} < CURDATE() THEN 1 ELSE 0 END) AS jml_terlambat";
            } else {
                $sql .= ", 0 AS jml_terlambat";
            }

            $sql .= ", COUNT(*) AS total_baris FROM peminjaman";

            if ($qRes = $conn->query($sql)) {
                if ($row = $qRes->fetch_assoc()) {
                    if ((int) ($row["total_baris"] ?? 0) > 0) {
                        $dbCounts["hasData"] = true;
                        $dbCounts["dipinjam"] = (int) ($row["jml_pinjam"] ?? 0);
                        $dbCounts["dikembalikan"] = (int) ($row["jml_kembali"] ?? 0);
                        $dbCounts["terlambat"] = (int) ($row["jml_terlambat"] ?? 0);
                    }
                }
                $qRes->free();
            }
        }
    }
    $tblRes->free();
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
                    <p>Jumlah orang yang meminjam buku setiap bulan</p>

                    <div class="bar-chart">

                        <div class="bar-item">
                            <div class="bar" style="height: 40%;">
                                <small>40%</small>
                            </div>
                            <span>Mei</span>
                        </div>

                        <div class="bar-item">
                            <div class="bar" style="height: 85%;">
                                <small>85%</small>
                            </div>
                            <span>Juni</span>
                        </div>

                        <div class="bar-item">
                            <div class="bar" style="height: 80%;">
                                <small>80%</small>
                            </div>
                            <span>Juli</span>
                        </div>

                        <div class="bar-item">
                            <div class="bar" style="height: 40%;">
                                <small>40%</small>
                            </div>
                            <span>Agustus</span>
                        </div>

                        <div class="bar-item">
                            <div class="bar" style="height: 65%;">
                                <small>65%</small>
                            </div>
                            <span>September</span>
                        </div>

                        <div class="bar-item">
                            <div class="bar" style="height: 90%;">
                                <small>90%</small>
                            </div>
                            <span>Oktober</span>
                        </div>

                    </div>
                </div>

                <!-- Diagram Lingkaran 1 -->
                <div class="chart-box">
                    <h2>Status Peminjaman Berdasarkan Bulan</h2>
                    <p>Persentase peminjaman berdasarkan bulan</p>

                    <div class="pie-chart pie-month"></div>

                    <div class="chart-legend">
                        <span><i class="dot m-mei"></i>Mei</span>
                        <span><i class="dot m-juni"></i>Juni</span>
                        <span><i class="dot m-juli"></i>Juli</span>
                        <span><i class="dot m-agustus"></i>Agustus</span>
                        <span><i class="dot m-september"></i>September</span>
                        <span><i class="dot m-oktober"></i>Oktober</span>
                    </div>
                </div>

                <!-- Diagram Lingkaran 2 -->
                <div class="chart-box">
                    <h2>Status Peminjaman</h2>
                    <p>Perbandingan status peminjaman buku</p>

                    <div class="pie-chart pie-status" id="statusPieChart"></div>

                    <div class="chart-legend">
                        <span><i class="dot s-dipinjam"></i>Dipinjam (<strong id="countDipinjam">0</strong>)</span>
                        <span><i class="dot s-dikembalikan"></i>Dikembalikan (<strong id="countDikembalikan">0</strong>)</span>
                        <span><i class="dot s-terlambat"></i>Terlambat (<strong id="countTerlambat">0</strong>)</span>
                    </div>
                </div>

            </section>

        </main>
    </div>

    <script>
        const LOANS_KEY = "bookspace_loans";
        const DB_SUMMARY = <?= json_encode($dbCounts, JSON_UNESCAPED_UNICODE) ?>;

        function renderPieChart(dipinjam, dikembalikan, terlambat) {
            document.getElementById("countDipinjam").textContent = dipinjam;
            document.getElementById("countDikembalikan").textContent = dikembalikan;
            document.getElementById("countTerlambat").textContent = terlambat;

            const total = dipinjam + dikembalikan + terlambat;
            const pieEl = document.getElementById("statusPieChart");

            if (total > 0 && pieEl) {
                const pDipinjam = (dipinjam / total) * 100;
                const pDikembalikan = (dikembalikan / total) * 100;
                const stop1 = pDipinjam.toFixed(1);
                const stop2 = (pDipinjam + pDikembalikan).toFixed(1);

                pieEl.style.background = `conic-gradient(
                    #f0ad4e 0% ${stop1}%,
                    #285943 ${stop1}% ${stop2}%,
                    #c63b3b ${stop2}% 100%
                )`;
            }
        }

        function updateStatusSummary() {
            if (DB_SUMMARY && DB_SUMMARY.hasData) {
                renderPieChart(
                    Number(DB_SUMMARY.dipinjam) || 0,
                    Number(DB_SUMMARY.dikembalikan) || 0,
                    Number(DB_SUMMARY.terlambat) || 0
                );
                return;
            }

            const raw = localStorage.getItem(LOANS_KEY);
            const loans = raw ? JSON.parse(raw) : [];
            const today = new Date().toISOString().split("T")[0];

            let dipinjam = 0;
            let dikembalikan = 0;
            let terlambat = 0;

            loans.forEach(item => {
                if (item.status === "Dikembalikan" || item.status === "Kembali") {
                    dikembalikan++;
                } else {
                    dipinjam++;
                    if (item.returnDate && item.returnDate < today) {
                        terlambat++;
                    }
                }
            });

            if (loans.length === 0) {
                dipinjam = 2;
                dikembalikan = 2;
                terlambat = 0;
            }

            renderPieChart(dipinjam, dikembalikan, terlambat);
        }

        updateStatusSummary();
    </script>

</body>
</html>