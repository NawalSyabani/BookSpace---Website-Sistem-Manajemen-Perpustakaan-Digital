<?php
session_start();

// Cek apakah sudah login dan berperan sebagai admin
if (!isset($_SESSION["id_anggota"]) || strtolower($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../auth/index.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

$pesan = "";
$tipePesan = "info";

function bukuHasColumn(mysqli $conn, string $col): bool
{
    $stmt = $conn->prepare("SHOW COLUMNS FROM `buku` LIKE ?");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param("s", $col);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = ($res && $res->num_rows > 0);
    $stmt->close();
    return $exists;
}

$colJudul = bukuHasColumn($conn, "Judul_Buku") ? "Judul_Buku" : (bukuHasColumn($conn, "judul_buku") ? "judul_buku" : (bukuHasColumn($conn, "Judul") ? "Judul" : (bukuHasColumn($conn, "judul") ? "judul" : null)));
$colPenulis = bukuHasColumn($conn, "Penulis") ? "Penulis" : (bukuHasColumn($conn, "penulis") ? "penulis" : null);
$colTahun = bukuHasColumn($conn, "Tahun_Terbit") ? "Tahun_Terbit" : (bukuHasColumn($conn, "tahun_terbit") ? "tahun_terbit" : (bukuHasColumn($conn, "Tahun") ? "Tahun" : null));
$colKategori = bukuHasColumn($conn, "Kategori") ? "Kategori" : (bukuHasColumn($conn, "kategori") ? "kategori" : null);
$colDeskripsi = bukuHasColumn($conn, "Deskripsi") ? "Deskripsi" : (bukuHasColumn($conn, "deskripsi") ? "deskripsi" : null);

// Tambah buku baru ke tabel 'buku'
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "add_book") {
    $judul = trim($_POST["judul"] ?? "");
    $penulis = trim($_POST["penulis"] ?? "");
    $tahunTerbit = (int) ($_POST["tahun_terbit"] ?? 0);
    $kategori = trim($_POST["kategori"] ?? "");
    $deskripsi = trim($_POST["deskripsi"] ?? "");

    if ($judul === "" || $penulis === "" || $tahunTerbit <= 0 || $kategori === "") {
        $pesan = "Semua field buku wajib diisi dengan benar.";
        $tipePesan = "error";
    } elseif ($colJudul === null || $colPenulis === null || $colTahun === null || $colKategori === null) {
        $pesan = "Struktur kolom pada tabel 'buku' belum sesuai.";
        $tipePesan = "error";
    } else {
        $insertCols = ["`{$colJudul}`", "`{$colPenulis}`", "`{$colTahun}`", "`{$colKategori}`"];
        $placeholders = ["?", "?", "?", "?"];
        $types = "ssis";
        $params = [$judul, $penulis, $tahunTerbit, $kategori];

        if ($colDeskripsi !== null) {
            $insertCols[] = "`{$colDeskripsi}`";
            $placeholders[] = "?";
            $types .= "s";
            $params[] = $deskripsi !== "" ? $deskripsi : "Buku kategori {$kategori} karya {$penulis} (terbit tahun {$tahunTerbit}).";
        }

        $sqlInsert = "INSERT INTO `buku` (" . implode(", ", $insertCols) . ") VALUES (" . implode(", ", $placeholders) . ")";
        $stmt = $conn->prepare($sqlInsert);

        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            if ($stmt->execute()) {
                $pesan = "Buku berhasil ditambahkan ke database.";
                $tipePesan = "success";
            } else {
                $pesan = "Gagal menambahkan buku: " . $stmt->error;
                $tipePesan = "error";
            }
            $stmt->close();
        } else {
            $pesan = "Query tambah buku gagal disiapkan. Periksa nama kolom pada tabel 'buku'.";
            $tipePesan = "error";
        }
    }
}

// Hapus buku berdasarkan ID
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "delete_book") {
    $idBuku = (int) ($_POST["id_buku"] ?? 0);

    if ($idBuku > 0) {
        $pkCol = bukuHasColumn($conn, "id_buku") ? "id_buku" : "id";

        $stmt = $conn->prepare("DELETE FROM `buku` WHERE `{$pkCol}` = ?");
        if ($stmt) {
            $stmt->bind_param("i", $idBuku);
            if ($stmt->execute()) {
                $pesan = "Buku berhasil dihapus.";
                $tipePesan = "success";
            } else {
                $pesan = "Gagal menghapus buku: " . $stmt->error;
                $tipePesan = "error";
            }
            $stmt->close();
        }
    }
}

// Ambil daftar buku dari database
$books = [];
$icons = ["📕", "📗", "📘", "📙", "💻", "🏛️"];

if ($res = $conn->query("SELECT * FROM `buku` ORDER BY `id_buku` ASC")) {
    $idx = 0;
    while ($row = $res->fetch_assoc()) {
        $idVal = $row["id_buku"] ?? ($row["id"] ?? 0);
        $titleVal = trim((string) ($row["Judul_Buku"] ?? ($row["judul_buku"] ?? ($row["Judul"] ?? ($row["judul"] ?? "Tanpa Judul")))));
        $writerVal = trim((string) ($row["Penulis"] ?? ($row["penulis"] ?? "Tidak Diketahui")));
        $yearVal = trim((string) ($row["Tahun_Terbit"] ?? ($row["tahun_terbit"] ?? ($row["Tahun"] ?? "-"))));
        $catVal = trim((string) ($row["Kategori"] ?? ($row["kategori"] ?? "Umum")));

        $books[] = [
            "id" => (int) $idVal,
            "title" => $titleVal !== "" ? $titleVal : "Tanpa Judul",
            "writer" => $writerVal !== "" ? $writerVal : "Tidak Diketahui",
            "year" => $yearVal !== "" ? $yearVal : "-",
            "category" => $catVal !== "" ? $catVal : "Umum",
            "icon" => $icons[$idx % count($icons)]
        ];
        $idx++;
    }
    $res->free();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Buku - BookSpace</title>
    <link rel="stylesheet" href="data_buku.css">
    <style>
        .alert-box {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 16px;
            font-size: 14px;
        }
        .alert-success { background: #dcfce7; color: #166534; }
        .alert-error { background: #fee2e2; color: #991b1b; }
        .alert-info { background: #e0f2fe; color: #075985; }
        .add-book-panel {
            background: #ffffff;
            padding: 18px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        }
        .add-book-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin-top: 12px;
        }
        .add-book-grid input,
        .add-book-grid select {
            width: 100%;
            padding: 9px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
        }
        .btn-delete-book {
            margin-top: 10px;
            padding: 6px 12px;
            border: none;
            border-radius: 6px;
            background: #ef4444;
            color: #fff;
            cursor: pointer;
            font-size: 12px;
        }
    </style>
</head>
<body>

    <div class="container">

        <!-- Sidebar Admin -->
        <aside class="sidebar">
            <h2>BookSpace</h2>

            <nav>
                <a href="dashboard_admin.php">Dashboard</a>
                <a href="data_buku.php" class="active">Buku</a>
                <a href="data_anggota.php">Anggota</a>
                <a href="peminjaman.php">Status Peminjaman</a>
                <a href="laporan.php">Laporan</a>
                <a href="logout.php">Log Out</a>
            </nav>
        </aside>

        <!-- Konten Utama -->
        <main class="main-content">

            <div class="page-header">
                <h1>Daftar Buku</h1>
                <button type="button" id="addBookBtn" class="btn-add">+ Tambah Buku</button>
            </div>

            <?php if ($pesan !== ""): ?>
                <div class="alert-box alert-<?= htmlspecialchars($tipePesan) ?>">
                    <?= htmlspecialchars($pesan) ?>
                </div>
            <?php endif; ?>

            <!-- Form Tambah Buku -->
            <section class="add-book-panel" id="addBookPanel" style="display: none;">
                <h2>Tambah Buku Baru</h2>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="add_book">
                    <div class="add-book-grid">
                        <input type="text" name="judul" placeholder="Judul buku" required>
                        <input type="text" name="penulis" placeholder="Nama penulis" required>
                        <input type="number" name="tahun_terbit" placeholder="Tahun terbit (cth: 2024)" min="1000" max="2099" required>
                        <select name="kategori" required>
                            <option value="">Pilih Kategori</option>
                            <option value="Novel">Novel</option>
                            <option value="Pendidikan">Pendidikan</option>
                            <option value="Teknologi">Teknologi</option>
                            <option value="Sejarah">Sejarah</option>
                        </select>
                        <?php if ($colDeskripsi !== null): ?>
                            <input type="text" name="deskripsi" placeholder="Deskripsi singkat buku (opsional)">
                        <?php endif; ?>
                    </div>
                    <div style="margin-top: 12px; display: flex; gap: 8px;">
                        <button type="submit" class="btn-add">Simpan Buku</button>
                        <button type="button" id="cancelAddBookBtn">Batal</button>
                    </div>
                </form>
            </section>

            <!-- Pencarian Buku -->
            <div class="search-box">
                <input type="text" id="searchInput" placeholder="Cari judul buku atau penulis...">
                <button type="button" id="searchBtn">Cari</button>
            </div>

            <div class="book-layout">

                <!-- Filter Buku -->
                <aside class="filter-box">
                    <h2>Filter Buku</h2>

                    <label for="writer">Penulis</label>
                    <input type="text" id="writer" placeholder="Nama penulis">

                    <label for="year">Tahun Terbit</label>
                    <input type="number" id="year" placeholder="Contoh: 2021">

                    <label for="category">Kategori</label>
                    <select id="category">
                        <option value="">Semua Kategori</option>
                        <option value="novel">Novel</option>
                        <option value="pendidikan">Pendidikan</option>
                        <option value="teknologi">Teknologi</option>
                        <option value="sejarah">Sejarah</option>
                    </select>

                    <div class="filter-actions">
                        <button type="button" id="filterBtn">Terapkan</button>
                        <button type="button" id="resetFilterBtn">Reset</button>
                    </div>
                </aside>

                <!-- Daftar Buku -->
                <section class="book-list">
                    <h2>Daftar Koleksi Buku</h2>

                    <div class="book-grid" id="bookGrid">
                        <?php if (count($books) > 0): ?>
                            <?php foreach ($books as $book): ?>
                                <div
                                    class="book-card"
                                    data-title="<?= htmlspecialchars(strtolower($book["title"])) ?>"
                                    data-writer="<?= htmlspecialchars(strtolower($book["writer"])) ?>"
                                    data-year="<?= htmlspecialchars($book["year"]) ?>"
                                    data-category="<?= htmlspecialchars(strtolower($book["category"])) ?>"
                                >
                                    <div class="book-cover"><?= htmlspecialchars($book["icon"]) ?></div>
                                    <h3><?= htmlspecialchars($book["title"]) ?></h3>
                                    <p><?= htmlspecialchars($book["writer"]) ?> • <?= htmlspecialchars($book["year"]) ?></p>
                                    <small><?= htmlspecialchars(ucfirst(strtolower($book["category"]))) ?></small>

                                    <?php if ($book["id"] > 0): ?>
                                        <form method="POST" action="" onsubmit="return confirm('Hapus buku ini?');">
                                            <input type="hidden" name="action" value="delete_book">
                                            <input type="hidden" name="id_buku" value="<?= $book["id"] ?>">
                                            <button type="submit" class="btn-delete-book">Hapus</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p>Belum ada data buku di database. Klik <strong>+ Tambah Buku</strong> untuk menambahkan.</p>
                        <?php endif; ?>
                    </div>

                    <p id="emptyBookMessage" style="display: none;">
                        Tidak ada buku yang sesuai dengan pencarian atau filter.
                    </p>
                </section>

            </div>
        </main>
    </div>

    <script>
        const searchInput = document.getElementById("searchInput");
        const searchBtn = document.getElementById("searchBtn");
        const writerInput = document.getElementById("writer");
        const yearInput = document.getElementById("year");
        const categorySelect = document.getElementById("category");
        const filterBtn = document.getElementById("filterBtn");
        const resetFilterBtn = document.getElementById("resetFilterBtn");
        const addBookBtn = document.getElementById("addBookBtn");
        const addBookPanel = document.getElementById("addBookPanel");
        const cancelAddBookBtn = document.getElementById("cancelAddBookBtn");
        const bookCards = document.querySelectorAll(".book-card");
        const emptyBookMessage = document.getElementById("emptyBookMessage");

        function applyFilter() {
            const keyword = searchInput.value.toLowerCase().trim();
            const writerKeyword = writerInput.value.toLowerCase().trim();
            const yearKeyword = yearInput.value.trim();
            const selectedCategory = categorySelect.value.toLowerCase().trim();

            let visibleCount = 0;

            bookCards.forEach(card => {
                const title = card.dataset.title || "";
                const writer = card.dataset.writer || "";
                const year = (card.dataset.year || "").trim();
                const category = card.dataset.category || "";

                const matchSearch = !keyword || title.includes(keyword) || writer.includes(keyword);
                const matchWriter = !writerKeyword || writer.includes(writerKeyword);
                const matchYear = !yearKeyword || year === yearKeyword;
                const matchCategory = !selectedCategory || category === selectedCategory;

                if (matchSearch && matchWriter && matchYear && matchCategory) {
                    card.style.display = "block";
                    visibleCount++;
                } else {
                    card.style.display = "none";
                }
            });

            if (bookCards.length > 0) {
                emptyBookMessage.style.display = visibleCount === 0 ? "block" : "none";
            }
        }

        searchInput.addEventListener("input", applyFilter);
        searchBtn.addEventListener("click", applyFilter);
        filterBtn.addEventListener("click", applyFilter);

        resetFilterBtn.addEventListener("click", () => {
            searchInput.value = "";
            writerInput.value = "";
            yearInput.value = "";
            categorySelect.value = "";
            applyFilter();
        });

        addBookBtn.addEventListener("click", () => {
            const isHidden = addBookPanel.style.display === "none";
            addBookPanel.style.display = isHidden ? "block" : "none";
        });

        cancelAddBookBtn.addEventListener("click", () => {
            addBookPanel.style.display = "none";
        });
    </script>

</body>
</html>