<?php
session_start();

// Cek apakah sudah login dan berperan sebagai admin
if (!isset($_SESSION["id_anggota"]) || strtolower($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../auth/index.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

$namaAdmin = $_SESSION["nama"] ?? "Admin";

// Nilai awal (fallback jika query belum disesuaikan dengan nama tabel/kolom)
$totalBooks   = 6;
$totalMembers = 1;
$activeLoans  = 0;
$lateLoans    = 0;

// 1. Hitung total buku (sesuaikan nama tabel jika bukan 'buku')
if ($resBooks = $conn->query("SELECT COUNT(*) AS total FROM buku")) {
    if ($row = $resBooks->fetch_assoc()) {
        $totalBooks = (int) $row["total"];
    }
    $resBooks->free();
}

// 2. Hitung total anggota siswa
if ($resMembers = $conn->query("SELECT COUNT(*) AS total FROM anggota WHERE LOWER(Role) = 'siswa'")) {
    if ($row = $resMembers->fetch_assoc()) {
        $totalMembers = (int) $row["total"];
    }
    $resMembers->free();
}

// 3. Hitung peminjaman aktif & terlambat (sesuaikan nama tabel & kolom jika berbeda)
if ($resActive = $conn->query("SELECT COUNT(*) AS total FROM peminjaman WHERE Status = 'Dipinjam'")) {
    if ($row = $resActive->fetch_assoc()) {
        $activeLoans = (int) $row["total"];
    }
    $resActive->free();
}

if ($resLate = $conn->query("SELECT COUNT(*) AS total FROM peminjaman WHERE Status = 'Dipinjam' AND Tanggal_Kembali < CURDATE()")) {
    if ($row = $resLate->fetch_assoc()) {
        $lateLoans = (int) $row["total"];
    }
    $resLate->free();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - BookSpace</title>

    <!-- Menghubungkan file CSS -->
    <link rel="stylesheet" href="dashboard_admin.css">
</head>
<body>

    <div class="container">

        <!-- Sidebar / Menu Navigasi -->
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

        <!-- Konten Utama Dashboard -->
        <main class="main-content">

            <div class="page-header">
                <div>
                    <h1>Dashboard Admin</h1>
                    <p>Selamat datang, <strong><?= htmlspecialchars($namaAdmin) ?></strong>, di halaman Admin BookSpace.</p>
                </div>
                <div class="quick-actions">
                    <a href="data_buku.php" class="btn-primary">+ Kelola Buku</a>
                    <a href="peminjaman.php" class="btn-secondary">Cek Peminjaman</a>
                </div>
            </div>

            <!-- Ringkasan Data -->
            <section class="summary">

                <div class="card">
                    <h3>Total Buku</h3>
                    <p id="totalBooks"><?= $totalBooks ?></p>
                </div>

                <div class="card">
                    <h3>Anggota</h3>
                    <p id="totalMembers"><?= $totalMembers ?></p>
                </div>

                <div class="card">
                    <h3>Peminjaman</h3>
                    <p id="activeLoans"><?= $activeLoans ?></p>
                </div>

                <div class="card">
                    <h3>Terlambat</h3>
                    <p id="lateLoans"><?= $lateLoans ?></p>
                </div>

            </section>

            <!-- Statistik Peminjaman -->
            <section class="statistics">
                <h2>Statistik Peminjaman</h2>

                <div class="chart-placeholder" id="monthlyChart">
                    <div class="bar" data-month="Jan" data-count="12"><span>Jan</span><small>12</small></div>
                    <div class="bar" data-month="Feb" data-count="18"><span>Feb</span><small>18</small></div>
                    <div class="bar" data-month="Mar" data-count="15"><span>Mar</span><small>15</small></div>
                    <div class="bar" data-month="Apr" data-count="22"><span>Apr</span><small>22</small></div>
                    <div class="bar" data-month="Mei" data-count="19"><span>Mei</span><small>19</small></div>
                    <div class="bar" data-month="Jun" data-count="25"><span>Jun</span><small>25</small></div>
                </div>
            </section>

            <!-- Aktivitas Terbaru -->
            <section class="activities">
                <h2>Aktivitas Terbaru</h2>

                <ul id="activityList">
                    <li>Anggota melakukan pendaftaran.</li>
                    <li>Anggota melakukan peminjaman buku.</li>
                    <li>Anggota melakukan pengembalian buku.</li>
                    <li>Data buku diperbarui.</li>
                </ul>
            </section>

        </main>
    </div>

    <script>
        const LOANS_KEY = "bookspace_loans";

        function getLoans() {
            const raw = localStorage.getItem(LOANS_KEY);
            return raw ? JSON.parse(raw) : [];
        }

        function updateAdminDashboardFromLocalStorage() {
            const loans = getLoans();
            if (loans.length === 0) return;

            const active = loans.filter(item => item.status === "Dipinjam");
            const today = new Date().toISOString().split("T")[0];
            const lateCount = active.filter(item => item.returnDate && item.returnDate < today).length;

            // Update angka jika data localStorage tersedia
            if (active.length > 0) {
                document.getElementById("activeLoans").textContent = active.length;
                document.getElementById("lateLoans").textContent = lateCount;
            }

            const activityList = document.getElementById("activityList");
            const latestItems = [...loans].reverse().slice(0, 4);

            activityList.innerHTML = latestItems.map(item => {
                if (item.status === "Dikembalikan") {
                    return `<li>Buku "<strong>${item.title}</strong>" telah dikembalikan (${item.returnedDate || "-"}).</li>`;
                }
                return `<li>Buku "<strong>${item.title}</strong>" sedang dipinjam (jatuh tempo: ${item.returnDate || "-"}).</li>`;
            }).join("");
        }

        updateAdminDashboardFromLocalStorage();
    </script>

</body>
</html>