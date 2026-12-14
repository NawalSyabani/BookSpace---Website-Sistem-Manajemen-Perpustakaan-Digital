<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

if (!isset($_SESSION["id_anggota"]) || strtolower($_SESSION["role"] ?? "") !== "siswa") {
    header("Location: login.php");
    exit;
}

$idAnggota = (int) $_SESSION["id_anggota"];

// Metadata tambahan agar judul buku dari tabel buku tetap tampil rapi dengan penulis & kategori
$bookMetaMap = [
    "laskar pelangi" => [
        "author" => "Andrea Hirata",
        "category" => "Novel",
    ],
    "bumi" => [
        "author" => "Tere Liye",
        "category" => "Novel",
    ],
    "atomic habits" => [
        "author" => "James Clear",
        "category" => "Pendidikan",
    ],
    "negeri 5 menara" => [
        "author" => "Ahmad Fuadi",
        "category" => "Novel",
    ],
    "dasar pemrograman modern" => [
        "author" => "Budi Raharjo",
        "category" => "Teknologi",
    ],
    "jejak sejarah nusantara" => [
        "author" => "Sartono Kartodirdjo",
        "category" => "Sejarah",
    ],
];

$historyItems = [];
$stmt = $conn->prepare("
    SELECT
        p.id_peminjaman,
        p.id_buku,
        p.Tanggal_Peminjaman,
        p.Tanggal_Kembali,
        p.Status,
        b.Judul_Buku
    FROM peminjaman p
    INNER JOIN buku b ON p.id_buku = b.id_buku
    WHERE p.id_anggota = ?
      AND LOWER(TRIM(p.Status)) = 'dikembalikan'
    ORDER BY p.id_peminjaman DESC
");

if ($stmt) {
    $stmt->bind_param("i", $idAnggota);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $judul = trim($row["Judul_Buku"] ?? "");
        $key = strtolower($judul);
        $meta = $bookMetaMap[$key] ?? [
            "author" => "-",
            "category" => "Umum",
        ];

        $historyItems[] = [
            "id_peminjaman" => (int) $row["id_peminjaman"],
            "title" => $judul,
            "author" => $meta["author"],
            "category" => $meta["category"],
            "borrowDate" => $row["Tanggal_Peminjaman"] ?? "-",
            "returnDate" => $row["Tanggal_Kembali"] ?? "-",
            "status" => $row["Status"] ?? "Dikembalikan",
        ];
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Peminjaman - BookSpace</title>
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
            <li class="active"><a href="riwayat.php">📋 Riwayat</a></li>
            <li><a href="profil.php">👤 Profil Saya</a></li>
        </ul>
        <a href="logout.php" class="logout">🚪 Keluar</a>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="main-content">
        <header class="header">
            <h1>Riwayat Peminjaman</h1>
            <p>Catatan buku yang sudah selesai kamu pinjam dan kembalikan.</p>
        </header>

        <section class="book-section">
            <?php if (count($historyItems) === 0): ?>
                <p id="noHistoryMessage" class="empty-message">
                    Belum ada riwayat peminjaman yang selesai. Selesaikan pengembalian buku di menu <a href="peminjaman.php">Peminjaman</a>.
                </p>
            <?php else: ?>
                <div id="historyContainer" class="loan-list">
                    <?php foreach ($historyItems as $item): ?>
                        <div class="loan-card">
                            <div>
                                <h3><?= htmlspecialchars($item["title"]) ?></h3>
                                <p class="loan-meta">
                                    Penulis: <?= htmlspecialchars($item["author"]) ?> •
                                    Kategori: <?= htmlspecialchars($item["category"]) ?>
                                </p>
                                <p class="loan-dates">
                                    Pinjam: <strong><?= htmlspecialchars($item["borrowDate"]) ?></strong> |
                                    Jatuh Tempo: <strong><?= htmlspecialchars($item["returnDate"]) ?></strong>
                                </p>
                            </div>
                            <div class="loan-actions">
                                <span class="returned-badge"><?= htmlspecialchars($item["status"]) ?></span>
                                <a href="katalog_buku.php" class="reborrow-link">Pinjam Lagi</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

</body>
</html>