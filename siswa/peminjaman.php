<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

if (!isset($_SESSION["id_anggota"]) || strtolower($_SESSION["role"] ?? "") !== "siswa") {
    header("Location: login.php");
    exit;
}

$idAnggota = (int) $_SESSION["id_anggota"];
$selectedBukuId = (int) ($_GET["id_buku"] ?? 0);
$pesan = "";
$tipePesan = "";

// 1. Proses pinjam buku baru ke tabel peminjaman
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["aksi"] ?? "") === "pinjam") {
    $idBuku = (int) ($_POST["id_buku"] ?? 0);
    $tglPinjam = trim($_POST["tanggal_peminjaman"] ?? "");
    $tglKembali = trim($_POST["tanggal_kembali"] ?? "");
    $selectedBukuId = $idBuku;

    if ($idBuku <= 0 || $tglPinjam === "" || $tglKembali === "") {
        $pesan = "Pilih buku serta lengkapi tanggal pinjam dan tanggal kembali.";
        $tipePesan = "error";
    } elseif ($tglKembali < $tglPinjam) {
        $pesan = "Tanggal kembali tidak boleh lebih awal dari tanggal pinjam.";
        $tipePesan = "error";
    } else {
        $cek = $conn->prepare(
            "SELECT id_peminjaman FROM peminjaman WHERE id_anggota = ? AND id_buku = ? AND Status = 'Dipinjam' LIMIT 1"
        );
        $cek->bind_param("ii", $idAnggota, $idBuku);
        $cek->execute();
        $resCek = $cek->get_result();

        if ($resCek && $resCek->num_rows > 0) {
            $pesan = "Kamu masih memiliki status Dipinjam untuk buku ini.";
            $tipePesan = "error";
        } else {
            $status = "Dipinjam";
            $ins = $conn->prepare(
                "INSERT INTO peminjaman (id_buku, id_anggota, Tanggal_Peminjaman, Tanggal_Kembali, Status)
                 VALUES (?, ?, ?, ?, ?)"
            );
            $ins->bind_param("iisss", $idBuku, $idAnggota, $tglPinjam, $tglKembali, $status);

            if ($ins->execute()) {
                $ins->close();
                $cek->close();
                header("Location: peminjaman.php?status=dipinjam");
                exit;
            } else {
                $pesan = "Gagal menyimpan peminjaman ke database.";
                $tipePesan = "error";
            }
            $ins->close();
        }
        $cek->close();
    }
}

// 2. Proses kembalikan buku (update Status menjadi 'Dikembalikan')
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["aksi"] ?? "") === "kembalikan") {
    $idPeminjaman = (int) ($_POST["id_peminjaman"] ?? 0);
    $tglKembaliAktual = date("Y-m-d");

    if ($idPeminjaman > 0) {
        $upd = $conn->prepare(
            "UPDATE peminjaman
             SET Status = 'Dikembalikan', Tanggal_Kembali = ?
             WHERE id_peminjaman = ? AND id_anggota = ?"
        );
        $upd->bind_param("sii", $tglKembaliAktual, $idPeminjaman, $idAnggota);

        if ($upd->execute()) {
            $upd->close();
            header("Location: peminjaman.php?status=dikembalikan");
            exit;
        } else {
            $pesan = "Gagal memperbarui status pengembalian.";
            $tipePesan = "error";
        }
        $upd->close();
    }
}

if (($_GET["status"] ?? "") === "dipinjam") {
    $pesan = "Peminjaman buku berhasil disimpan!";
    $tipePesan = "sukses";
} elseif (($_GET["status"] ?? "") === "dikembalikan") {
    $pesan = "Buku berhasil dikembalikan!";
    $tipePesan = "sukses";
}

// Ambil daftar buku
$daftarBuku = [];
$qBuku = $conn->query("SELECT id_buku, Judul_Buku, Penulis, Kategori FROM buku ORDER BY Judul_Buku ASC");
if ($qBuku) {
    while ($row = $qBuku->fetch_assoc()) {
        $daftarBuku[] = $row;
    }
    $qBuku->free();
}

// Ambil peminjaman aktif milik siswa ini
$activeLoans = [];
$stmtLoans = $conn->prepare("
    SELECT
        p.id_peminjaman,
        p.Tanggal_Peminjaman,
        p.Tanggal_Kembali,
        p.Status,
        b.Judul_Buku,
        b.Penulis,
        b.Kategori
    FROM peminjaman p
    INNER JOIN buku b ON p.id_buku = b.id_buku
    WHERE p.id_anggota = ? AND p.Status = 'Dipinjam'
    ORDER BY p.id_peminjaman DESC
");
if ($stmtLoans) {
    $stmtLoans->bind_param("i", $idAnggota);
    $stmtLoans->execute();
    $resLoans = $stmtLoans->get_result();
    while ($row = $resLoans->fetch_assoc()) {
        $activeLoans[] = $row;
    }
    $stmtLoans->close();
}

$defaultPinjam = date("Y-m-d");
$defaultKembali = date("Y-m-d", strtotime("+7 days"));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Peminjaman Buku - BookSpace</title>
    <link rel="stylesheet" href="katalog_buku.css">
    <style>
        .pinjam-form-box {
            background: #fff;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 24px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        }
        .pinjam-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 14px;
            margin-bottom: 14px;
        }
        .pinjam-field label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
        }
        .pinjam-field select,
        .pinjam-field input {
            width: 100%;
            padding: 9px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            box-sizing: border-box;
        }
        .notif-sukses {
            padding: 12px 16px;
            background: #dcfce7;
            color: #166534;
            border-radius: 8px;
            margin-bottom: 16px;
        }
        .notif-error {
            padding: 12px 16px;
            background: #fee2e2;
            color: #991b1b;
            border-radius: 8px;
            margin-bottom: 16px;
        }
    </style>
</head>
<body>

    <!-- SIDEBAR -->
    <aside class="sidebar">
        <h2 class="logo">📚 BookSpace</h2>
        <ul class="menu">
            <li><a href="dashboard_siswa.php">🏠 Dashboard</a></li>
            <li><a href="katalog_buku.php">📖 Katalog Buku</a></li>
            <li class="active"><a href="peminjaman.php">📚 Peminjaman</a></li>
            <li><a href="riwayat.php">📋 Riwayat</a></li>
            <li><a href="profil.php">👤 Profil Saya</a></li>
        </ul>
        <a href="logout.php" class="logout">🚪 Keluar</a>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="main-content">
        <header class="header">
            <h1>Daftar Peminjaman Aktif</h1>
            <p>Kelola buku yang sedang kamu pinjam dan kembalikan tepat waktu.</p>
        </header>

        <?php if ($pesan !== ""): ?>
            <div class="<?= $tipePesan === "sukses" ? "notif-sukses" : "notif-error" ?>">
                <?= htmlspecialchars($pesan) ?>
            </div>
        <?php endif; ?>

        <!-- FORM AJUKAN PEMINJAMAN -->
        <section class="pinjam-form-box">
            <h2 style="margin-top:0;">Ajukan Peminjaman Baru</h2>
            <form method="POST" action="">
                <input type="hidden" name="aksi" value="pinjam">
                <div class="pinjam-grid">
                    <div class="pinjam-field">
                        <label for="id_buku">Pilih Buku</label>
                        <select id="id_buku" name="id_buku" required>
                            <option value="">-- Pilih Buku --</option>
                            <?php foreach ($daftarBuku as $buku): ?>
                                <option
                                    value="<?= (int) $buku["id_buku"] ?>"
                                    <?= $selectedBukuId === (int) $buku["id_buku"] ? "selected" : "" ?>
                                >
                                    <?= htmlspecialchars($buku["Judul_Buku"]) ?> (<?= htmlspecialchars($buku["Penulis"]) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="pinjam-field">
                        <label for="tanggal_peminjaman">Tanggal Pinjam</label>
                        <input
                            type="date"
                            id="tanggal_peminjaman"
                            name="tanggal_peminjaman"
                            value="<?= htmlspecialchars($defaultPinjam) ?>"
                            required
                        >
                    </div>

                    <div class="pinjam-field">
                        <label for="tanggal_kembali">Jatuh Tempo / Kembali</label>
                        <input
                            type="date"
                            id="tanggal_kembali"
                            name="tanggal_kembali"
                            value="<?= htmlspecialchars($defaultKembali) ?>"
                            required
                        >
                    </div>
                </div>
                <button type="submit" class="return-button">Pinjam Buku</button>
            </form>
        </section>

        <!-- DAFTAR PEMINJAMAN AKTIF -->
        <section class="book-section">
            <div id="activeLoansContainer" class="loan-list">
                <?php if (count($activeLoans) > 0): ?>
                    <?php foreach ($activeLoans as $loan): ?>
                        <div class="loan-card">
                            <div>
                                <h3><?= htmlspecialchars($loan["Judul_Buku"]) ?></h3>
                                <p class="loan-meta">
                                    Penulis: <?= htmlspecialchars($loan["Penulis"]) ?> • Kategori: <?= htmlspecialchars($loan["Kategori"]) ?>
                                </p>
                                <p class="loan-dates">
                                    Pinjam: <strong><?= htmlspecialchars($loan["Tanggal_Peminjaman"]) ?></strong> |
                                    Jatuh Tempo: <strong><?= htmlspecialchars($loan["Tanggal_Kembali"]) ?></strong>
                                </p>
                            </div>
                            <div class="loan-actions">
                                <span class="unavailable"><?= htmlspecialchars($loan["Status"]) ?></span>
                                <form method="POST" action="" style="display:inline;">
                                    <input type="hidden" name="aksi" value="kembalikan">
                                    <input type="hidden" name="id_peminjaman" value="<?= (int) $loan["id_peminjaman"] ?>">
                                    <button type="submit" class="return-button">
                                        Kembalikan Buku
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="empty-message">
                        Belum ada buku yang sedang dipinjam. Pilih buku di atas atau kunjungi <a href="katalog_buku.php">Katalog Buku</a> untuk meminjam.
                    </p>
                <?php endif; ?>
            </div>
        </section>
    </main>

</body>
</html>