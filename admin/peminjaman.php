
<?php
session_start();

require_once __DIR__ . "/../config/koneksi.php";

// Periksa akses admin
if (!isset($_SESSION["id_anggota"])) {
    header("Location: ../siswa/index.html");
    exit;
}

if (($_SESSION["role"] ?? "") !== "admin") {
    die("Akses ditolak. Akun ini bukan admin.");
}

function aman($teks): string {
    return htmlspecialchars((string) $teks, ENT_QUOTES, "UTF-8");
}

function tanggalIndonesia($tanggal): string {
    if (!$tanggal) {
        return "-";
    }

    return date("d-m-Y", strtotime($tanggal));
}

$pesan = "";

// DAFTAR STATUS
$daftarStatus = ["Semua", "Dipinjam", "Dikembalikan", "Terlambat"];

// PROSES PERUBAHAN STATUS
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $id_peminjaman = (int) ($_POST["id_peminjaman"] ?? 0);
    $status = $_POST["status"] ?? "";
    $filterSebelumnya = $_POST["filter"] ?? "Semua";

    $pilihanStatus = ["Dipinjam", "Dikembalikan", "Terlambat"];

    if (
        $id_peminjaman <= 0 ||
        !in_array($status, $pilihanStatus, true)
    ) {
        $pesan = "Data perubahan status tidak valid.";
    } else {

        $stmt = mysqli_prepare($conn, "
            UPDATE peminjaman
            SET Status = ?
            WHERE id_peminjaman = ?
        ");

        if (!$stmt) {
            die("Gagal menyiapkan perubahan status: " . mysqli_error($conn));
        }

        mysqli_stmt_bind_param($stmt, "si", $status, $id_peminjaman);

        if (mysqli_stmt_execute($stmt)) {

            mysqli_stmt_close($stmt);

            header(
                "Location: peminjaman.php?status=" .
                urlencode($filterSebelumnya) .
                "&pesan=berhasil"
            );
            exit;

        } else {
            $pesan = "Gagal memperbarui status peminjaman.";
        }

        mysqli_stmt_close($stmt);
    }
}

// PESAN BERHASIL
if (isset($_GET["pesan"]) && $_GET["pesan"] === "berhasil") {
    $pesan = "Status peminjaman berhasil diperbarui.";
}

// FILTER STATUS
$filter = $_GET["status"] ?? "Semua";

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
        a.nama
    FROM peminjaman p
    INNER JOIN buku b ON p.id_buku = b.id_buku
    INNER JOIN anggota a ON p.id_anggota = a.id_anggota
";

if ($filter !== "Semua") {
    $sql .= " WHERE p.Status = ?";
}

$sql .= " ORDER BY p.id_peminjaman DESC";

if ($filter !== "Semua") {

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        die("Gagal menyiapkan query: " . mysqli_error($conn));
    }

    mysqli_stmt_bind_param($stmt, "s", $filter);
    mysqli_stmt_execute($stmt);

    $query = mysqli_stmt_get_result($stmt);

} else {

    $query = mysqli_query($conn, $sql);
}

if (!$query) {
    die("Gagal mengambil data peminjaman: " . mysqli_error($conn));
}

// SIMPAN DATA KE ARRAY
$daftarPeminjaman = [];

while ($row = mysqli_fetch_assoc($query)) {
    $daftarPeminjaman[] = $row;
}

if (isset($stmt)) {
    mysqli_stmt_close($stmt);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tes Status Peminjaman - BookSpace</title>
    <link rel="stylesheet" href="peminjaman.css">
</head>
<body>

<div class="container">

    <!-- SIDEBAR ADMIN -->
    <aside class="sidebar">
        <h2>BookSpace</h2>

        <nav>
            <a href="dashboard_admin.html">Dashboard</a>
            <a href="data_buku.php">Buku</a>
            <a href="data_anggota.php">Anggota</a>
            <a href="peminjaman.php" class="active">Status Peminjaman</a>
            <a href="laporan.php">Laporan</a>
            <a href="../siswa/logout.php">Log Out</a>
        </nav>
    </aside>

    <!-- KONTEN UTAMA -->
    <main class="main-content">

        <h1>Status Peminjaman</h1>

        <?php if ($pesan !== ""): ?>
            <p style="padding:12px; margin:15px 0; background:#e4f5e9; color:#285943; border-radius:8px;">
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

                            <tr>

                                <td>
                                    <strong>
                                        <?= aman($pinjam["Judul_Buku"]) ?>
                                    </strong>

                                    <span>
                                        <?= aman($pinjam["nama"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= tanggalIndonesia($pinjam["Tanggal_Peminjaman"]) ?>
                                </td>

                                <td>
                                    <?= tanggalIndonesia($pinjam["Tanggal_Kembali"]) ?>
                                </td>

                                <td>
                                    <span class="status-<?= strtolower($pinjam["Status"]) ?>">
                                        <?= aman($pinjam["Status"]) ?>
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
                                                <?= $pinjam["Status"] === "Dipinjam" ? "selected" : "" ?>>
                                                Dipinjam
                                            </option>

                                            <option value="Dikembalikan"
                                                <?= $pinjam["Status"] === "Dikembalikan" ? "selected" : "" ?>>
                                                Dikembalikan
                                            </option>

                                            <option value="Terlambat"
                                                <?= $pinjam["Status"] === "Terlambat" ? "selected" : "" ?>>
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