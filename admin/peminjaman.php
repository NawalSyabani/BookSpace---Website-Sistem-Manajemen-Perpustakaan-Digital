<?php
session_start();

require_once __DIR__ . "/../config/koneksi.php";

// Periksa akses admin
if (!isset($_SESSION["id_anggota"])) {
    header("Location: ../auth/index.php");
    exit;
}

if (strtolower($_SESSION["role"] ?? "") !== "admin") {
    die("Akses ditolak. Akun ini bukan admin.");
}

function aman($teks): string {
    return htmlspecialchars((string) $teks, ENT_QUOTES, "UTF-8");
}

function tanggalIndonesia($tanggal): string {
    if (!$tanggal) {
        return "-";
    }

    $timestamp = strtotime((string) $tanggal);
    return $timestamp ? date("d-m-Y", $timestamp) : aman($tanggal);
}

function kolomAda(mysqli $conn, string $tabel, string $kolom): bool {
    $stmt = $conn->prepare("SHOW COLUMNS FROM `{$tabel}` LIKE ?");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param("s", $kolom);
    $stmt->execute();
    $res = $stmt->get_result();
    $ada = ($res && $res->num_rows > 0);
    $stmt->close();
    return $ada;
}

$pesan = "";
$tipePesan = "sukses";

// DAFTAR STATUS
$daftarStatus = ["Semua", "Dipinjam", "Dikembalikan", "Terlambat"];

// Deteksi kolom nama di tabel anggota & stok di tabel buku
$kolNamaAnggota = kolomAda($conn, "anggota", "nama") ? "nama" : (kolomAda($conn, "anggota", "Nama") ? "Nama" : "id_anggota");
$adaStokBuku = kolomAda($conn, "buku", "Stok") ? "Stok" : (kolomAda($conn, "buku", "stok") ? "stok" : null);

// PROSES PERUBAHAN STATUS
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id_peminjaman = (int) ($_POST["id_peminjaman"] ?? 0);
    $statusBaru = trim((string) ($_POST["status"] ?? ""));
    $filterSebelumnya = trim((string) ($_POST["filter"] ?? "Semua"));

    if (!in_array($filterSebelumnya, $daftarStatus, true)) {
        $filterSebelumnya = "Semua";
    }

    $pilihanStatus = ["Dipinjam", "Dikembalikan", "Terlambat"];

    if ($id_peminjaman <= 0 || !in_array($statusBaru, $pilihanStatus, true)) {
        $pesan = "Data perubahan status tidak valid.";
        $tipePesan = "error";
    } else {
        $conn->begin_transaction();

        try {
            $stmtCek = $conn->prepare("
                SELECT id_buku, Status
                FROM peminjaman
                WHERE id_peminjaman = ?
                LIMIT 1
                FOR UPDATE
            ");
            if (!$stmtCek) {
                throw new Exception("Gagal memeriksa data peminjaman.");
            }

            $stmtCek->bind_param("i", $id_peminjaman);
            $stmtCek->execute();
            $resCek = $stmtCek->get_result();
            $dataLama = $resCek ? $resCek->fetch_assoc() : null;
            $stmtCek->close();

            if (!$dataLama) {
                throw new Exception("Data peminjaman tidak ditemukan.");
            }

            $idBuku = (int) $dataLama["id_buku"];
            $statusLama = strtolower(trim((string) ($dataLama["Status"] ?? "")));
            $statusBaruLower = strtolower($statusBaru);

            $stmtUpd = $conn->prepare("
                UPDATE peminjaman
                SET Status = ?
                WHERE id_peminjaman = ?
            ");
            if (!$stmtUpd) {
                throw new Exception("Gagal menyiapkan perubahan status.");
            }

            $stmtUpd->bind_param("si", $statusBaru, $id_peminjaman);
            if (!$stmtUpd->execute()) {
                throw new Exception("Gagal memperbarui status peminjaman.");
            }
            $stmtUpd->close();

            // Sinkronkan stok buku jika ada kolom stok di tabel buku
            if ($adaStokBuku !== null && $idBuku > 0) {
                $duluKembali = in_array($statusLama, ["dikembalikan", "kembali", "selesai"], true);
                $sekarangKembali = ($statusBaruLower === "dikembalikan");

                if (!$duluKembali && $sekarangKembali) {
                    $stmtStok = $conn->prepare("
                        UPDATE buku
                        SET `{$adaStokBuku}` = `{$adaStokBuku}` + 1
                        WHERE id_buku = ?
                    ");
                    if ($stmtStok) {
                        $stmtStok->bind_param("i", $idBuku);
                        $stmtStok->execute();
                        $stmtStok->close();
                    }
                } elseif ($duluKembali && !$sekarangKembali) {
                    $stmtStok = $conn->prepare("
                        UPDATE buku
                        SET `{$adaStokBuku}` = GREATEST(`{$adaStokBuku}` - 1, 0)
                        WHERE id_buku = ?
                    ");
                    if ($stmtStok) {
                        $stmtStok->bind_param("i", $idBuku);
                        $stmtStok->execute();
                        $stmtStok->close();
                    }
                }
            }

            $conn->commit();

            header(
                "Location: peminjaman.php?status=" .
                urlencode($filterSebelumnya) .
                "&pesan=berhasil"
            );
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $pesan = $e->getMessage() ?: "Gagal memperbarui status peminjaman.";
            $tipePesan = "error";
        }
    }
}

// PESAN BERHASIL
if (isset($_GET["pesan"]) && $_GET["pesan"] === "berhasil") {
    $pesan = "Status peminjaman berhasil diperbarui.";
    $tipePesan = "sukses";
}

// FILTER STATUS
$filter = trim((string) ($_GET["status"] ?? "Semua"));

if (!in_array($filter, $daftarStatus, true)) {
    $filter = "Semua";
}

// AMBIL DATA PEMINJAMAN DARI DATABASE
$sql = "
    SELECT
        p.id_peminjaman,
        p.id_buku,
        p.id_anggota,
        p.Tanggal_Peminjaman,
        p.Tanggal_Kembali,
        p.Status,
        b.Judul_Buku,
        a.`{$kolNamaAnggota}` AS nama_peminjam
    FROM peminjaman p
    INNER JOIN buku b ON p.id_buku = b.id_buku
    INNER JOIN anggota a ON p.id_anggota = a.id_anggota
";

if ($filter !== "Semua") {
    $sql .= " WHERE LOWER(TRIM(p.Status)) = LOWER(?)";
}

$sql .= " ORDER BY p.id_peminjaman DESC";

$daftarPeminjaman = [];

if ($filter !== "Semua") {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        die("Gagal menyiapkan query: " . $conn->error);
    }

    $stmt->bind_param("s", $filter);
    $stmt->execute();
    $res = $stmt->get_result();

    while ($res && ($row = $res->fetch_assoc())) {
        $daftarPeminjaman[] = $row;
    }

    $stmt->close();
} else {
    $query = $conn->query($sql);
    if (!$query) {
        die("Gagal mengambil data peminjaman: " . $conn->error);
    }

    while ($row = $query->fetch_assoc()) {
        $daftarPeminjaman[] = $row;
    }
    $query->free();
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

    <!-- SIDEBAR ADMIN -->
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

    <!-- KONTEN UTAMA -->
    <main class="main-content">

        <h1>Status Peminjaman</h1>

        <?php if ($pesan !== ""): ?>
            <p style="padding:12px; margin:15px 0; border-radius:8px; <?= $tipePesan === 'error' ? 'background:#fdecec; color:#9b1c1c;' : 'background:#e4f5e9; color:#285943;' ?>">
                <?= aman($pesan) ?>
            </p>
        <?php endif; ?>

        <!-- FILTER STATUS -->
        <div class="status-menu" id="statusMenu">

            <?php foreach ($daftarStatus as $status): ?>

                <a
                    href="peminjaman.php?status=<?= urlencode($status) ?>"
                    class="<?= $filter === $status ? 'active' : '' ?>"
                >
                    <?= aman($status) ?>
                </a>

            <?php endforeach; ?>

        </div>

        <!-- TABEL PEMINJAMAN -->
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

                    <?php if (count($daftarPeminjaman) > 0): ?>

                        <?php foreach ($daftarPeminjaman as $pinjam): ?>

                            <?php $statusSaatIni = trim((string) ($pinjam["Status"] ?? "")); ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= aman($pinjam["Judul_Buku"] ?? "-") ?>
                                    </strong>

                                    <span>
                                        <?= aman($pinjam["nama_peminjam"] ?? "-") ?>
                                    </span>
                                </td>

                                <td>
                                    <?= tanggalIndonesia($pinjam["Tanggal_Peminjaman"] ?? null) ?>
                                </td>

                                <td>
                                    <?= tanggalIndonesia($pinjam["Tanggal_Kembali"] ?? null) ?>
                                </td>

                                <td>
                                    <span class="status-<?= strtolower($statusSaatIni) ?>">
                                        <?= aman($statusSaatIni) ?>
                                    </span>
                                </td>

                                <td>

                                    <form method="POST" action="peminjaman.php">

                                        <input
                                            type="hidden"
                                            name="id_peminjaman"
                                            value="<?= (int) $pinjam["id_peminjaman"] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="filter"
                                            value="<?= aman($filter) ?>"
                                        >

                                        <select name="status" required>
                                            <option value="Dipinjam"
                                                <?= strcasecmp($statusSaatIni, "Dipinjam") === 0 ? "selected" : "" ?>>
                                                Dipinjam
                                            </option>

                                            <option value="Dikembalikan"
                                                <?= strcasecmp($statusSaatIni, "Dikembalikan") === 0 ? "selected" : "" ?>>
                                                Dikembalikan
                                            </option>

                                            <option value="Terlambat"
                                                <?= strcasecmp($statusSaatIni, "Terlambat") === 0 ? "selected" : "" ?>>
                                                Terlambat
                                            </option>
                                        </select>

                                        <button type="submit">
                                            Simpan
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5" style="text-align:center; padding:20px;">
                                Belum ada data peminjaman.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>
            </table>

        </section>

    </main>

</div>

</body>
</html>