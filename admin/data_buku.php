<?php
session_start();

if (!isset($_SESSION["id_anggota"]) || strtolower((string) ($_SESSION["role"] ?? "")) !== "admin") {
    header("Location: ../auth/index.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";
$conn->set_charset("utf8mb4");

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function eBuku($val): string {
    return htmlspecialchars((string) $val, ENT_QUOTES, "UTF-8");
}

function flashBuku(string $msg, string $type): void {
    $_SESSION["flash_buku_pesan"] = $msg;
    $_SESSION["flash_buku_tipe"]  = $type;
    header("Location: data_buku.php");
    exit;
}

$pesan = $_SESSION["flash_buku_pesan"] ?? "";
$tipePesan = $_SESSION["flash_buku_tipe"] ?? "info";
unset($_SESSION["flash_buku_pesan"], $_SESSION["flash_buku_tipe"]);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = (string) ($_POST["csrf_token"] ?? "");
    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        flashBuku("Token keamanan tidak valid. Muat ulang halaman.", "error");
    }

    $action = (string) ($_POST["action"] ?? "");

    if ($action === "add_book") {
        $judul    = trim((string) ($_POST["judul"] ?? ""));
        $penulis  = trim((string) ($_POST["penulis"] ?? ""));
        $tahun    = (int) ($_POST["tahun_terbit"] ?? 0);
        $penerbit = trim((string) ($_POST["penerbit"] ?? ""));
        $kategori = trim((string) ($_POST["kategori"] ?? ""));

        if ($judul === "" || $penulis === "" || $tahun < 1000 || $tahun > 2099 || $kategori === "") {
            flashBuku("Lengkapi judul, penulis, tahun (1000-2099), dan kategori.", "error");
        }

        $stmt = $conn->prepare(
            "INSERT INTO `buku` (`Judul_Buku`, `Penulis`, `Tahun_Terbit`, `Penerbit`, `Kategori`)
             VALUES (?, ?, ?, ?, ?)"
        );
        if (!$stmt) {
            flashBuku("Gagal menyiapkan query tambah buku.", "error");
        }
        $stmt->bind_param("ssiss", $judul, $penulis, $tahun, $penerbit, $kategori);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
            flashBuku("Buku berhasil ditambahkan ke database.", "success");
        }
        flashBuku("Gagal menambahkan buku ke database.", "error");
    }

    if ($action === "delete_book") {
        $idBuku = (int) ($_POST["id_buku"] ?? 0);
        if ($idBuku <= 0) {
            flashBuku("ID buku tidak valid.", "error");
        }

        $conn->begin_transaction();
        try {
            $stmtPinjam = $conn->prepare("DELETE FROM `peminjaman` WHERE `id_buku` = ?");
            if ($stmtPinjam) {
                $stmtPinjam->bind_param("i", $idBuku);
                $stmtPinjam->execute();
                $stmtPinjam->close();
            }

            $stmtDel = $conn->prepare("DELETE FROM `buku` WHERE `id_buku` = ?");
            if (!$stmtDel) {
                throw new Exception("Gagal menyiapkan query hapus buku.");
            }
            $stmtDel->bind_param("i", $idBuku);
            $stmtDel->execute();
            $affected = $stmtDel->affected_rows;
            $stmtDel->close();

            if ($affected <= 0) {
                throw new Exception("Buku tidak ditemukan.");
            }
            $conn->commit();
            flashBuku("Buku berhasil dihapus.", "success");
        } catch (Throwable $e) {
            $conn->rollback();
            flashBuku("Gagal menghapus buku: " . $e->getMessage(), "error");
        }
    }
}

$books = [];
$icons = ["📕", "📗", "📘", "📙", "💻", "🏛️"];
$res = $conn->query("SELECT `id_buku`, `Judul_Buku`, `Penulis`, `Tahun_Terbit`, `Penerbit`, `Kategori` FROM `buku` ORDER BY `id_buku` ASC");
if ($res) {
    $idx = 0;
    while ($row = $res->fetch_assoc()) {
        $books[] = [
            "id"        => (int) ($row["id_buku"] ?? 0),
            "title"     => (string) ($row["Judul_Buku"] ?? "Tanpa Judul"),
            "writer"    => (string) ($row["Penulis"] ?? "Tidak Diketahui"),
            "year"      => (string) ($row["Tahun_Terbit"] ?? "-"),
            "publisher" => (string) ($row["Penerbit"] ?? ""),
            "category"  => (string) ($row["Kategori"] ?? "Umum"),
            "icon"      => $icons[$idx % count($icons)],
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
        .alert-box { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 14px; }
        .alert-success { background: #dcfce7; color: #166534; }
        .alert-error { background: #fee2e2; color: #991b1b; }
        .alert-info { background: #e0f2fe; color: #075985; }
        .add-book-panel { background: #fff; padding: 18px; border-radius: 10px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .add-book-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-top: 12px; }
        .add-book-grid input, .add-book-grid select { width: 100%; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 6px; }
        .btn-delete-book { margin-top: 10px; padding: 6px 12px; border: none; border-radius: 6px; background: #ef4444; color: #fff; cursor: pointer; font-size: 12px; }
    </style>
</head>
<body>
<div class="container">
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

    <main class="main-content">
        <div class="page-header">
            <h1>Daftar Buku</h1>
            <button type="button" id="addBookBtn" class="btn-add">+ Tambah Buku</button>
        </div>

        <?php if ($pesan !== ""): ?>
            <div class="alert-box alert-<?= eBuku($tipePesan) ?>"><?= eBuku($pesan) ?></div>
        <?php endif; ?>

        <section class="add-book-panel" id="addBookPanel" style="display: none;">
            <h2>Tambah Buku Baru</h2>
            <form method="POST" action="data_buku.php">
                <input type="hidden" name="csrf_token" value="<?= eBuku($_SESSION["csrf_token"]) ?>">
                <input type="hidden" name="action" value="add_book">
                <div class="add-book-grid">
                    <input type="text" name="judul" placeholder="Judul buku" required>
                    <input type="text" name="penulis" placeholder="Nama penulis" required>
                    <input type="number" name="tahun_terbit" placeholder="Tahun terbit (cth: 2024)" min="1000" max="2099" required>
                    <input type="text" name="penerbit" placeholder="Penerbit (opsional)">
                    <select name="kategori" required>
                        <option value="">Pilih Kategori</option>
                        <option value="Novel">Novel</option>
                        <option value="Pendidikan">Pendidikan</option>
                        <option value="Teknologi">Teknologi</option>
                        <option value="Sejarah">Sejarah</option>
                    </select>
                </div>
                <div style="margin-top: 12px; display: flex; gap: 8px;">
                    <button type="submit" class="btn-add">Simpan Buku</button>
                    <button type="button" id="cancelAddBookBtn">Batal</button>
                </div>
            </form>
        </section>

        <div class="search-box">
            <input type="text" id="searchInput" placeholder="Cari judul buku atau penulis...">
            <button type="button" id="searchBtn">Cari</button>
        </div>

        <div class="book-layout">
            <aside class="filter-box">
                <h2>Filter Buku</h2>
                <label for="writer">Penulis</label>
                <input type="text" id="writer" placeholder="Nama penulis">
                <label for="year">Tahun Terbit</label>
                <input type="number" id="year" placeholder="Contoh: 2021" min="1000" step="1">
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

            <section class="book-list">
                <h2>Daftar Koleksi Buku (Total: <?= count($books) ?>)</h2>
                <div class="book-grid" id="bookGrid">
                    <?php if (count($books) > 0): ?>
                        <?php foreach ($books as $book): ?>
                            <div class="book-card"
                                 data-title="<?= eBuku(strtolower($book["title"])) ?>"
                                 data-writer="<?= eBuku(strtolower($book["writer"])) ?>"
                                 data-year="<?= eBuku($book["year"]) ?>"
                                 data-category="<?= eBuku(strtolower($book["category"])) ?>">
                                <div class="book-cover"><?= eBuku($book["icon"]) ?></div>
                                <h3><?= eBuku($book["title"]) ?></h3>
                                <p><?= eBuku($book["writer"]) ?> • <?= eBuku($book["year"]) ?></p>
                                <small><?= eBuku($book["category"]) ?><?= $book["publisher"] !== "" ? " • " . eBuku($book["publisher"]) : "" ?></small>
                                <form method="POST" action="data_buku.php" onsubmit="return confirm('Hapus buku ini beserta riwayat peminjamannya?');">
                                    <input type="hidden" name="csrf_token" value="<?= eBuku($_SESSION["csrf_token"]) ?>">
                                    <input type="hidden" name="action" value="delete_book">
                                    <input type="hidden" name="id_buku" value="<?= $book["id"] ?>">
                                    <button type="submit" class="btn-delete-book">Hapus</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p>Belum ada data buku di database.</p>
                    <?php endif; ?>
                </div>
                <p id="emptyBookMessage" style="display: none;">Tidak ada buku yang sesuai dengan pencarian atau filter.</p>
            </section>
        </div>
    </main>
</div>

<script>
    const searchInput = document.getElementById("searchInput");
    const writerInput = document.getElementById("writer");
    const yearInput = document.getElementById("year");
    const categorySelect = document.getElementById("category");
    const bookCards = document.querySelectorAll(".book-card");
    const emptyBookMessage = document.getElementById("emptyBookMessage");

    function applyFilter() {
        const kw = searchInput.value.toLowerCase().trim();
        const wr = writerInput.value.toLowerCase().trim();
        const yr = yearInput.value.trim();
        const cat = categorySelect.value.toLowerCase().trim();
        let visible = 0;
        bookCards.forEach(card => {
            const ok = (!kw || (card.dataset.title || "").includes(kw) || (card.dataset.writer || "").includes(kw))
                && (!wr || (card.dataset.writer || "").includes(wr))
                && (!yr || (card.dataset.year || "").trim() === yr)
                && (!cat || (card.dataset.category || "") === cat);
            card.style.display = ok ? "block" : "none";
            if (ok) visible++;
        });
        if (bookCards.length > 0) emptyBookMessage.style.display = visible === 0 ? "block" : "none";
    }
    [searchInput, writerInput, yearInput, categorySelect].forEach(el => el.addEventListener("input", applyFilter));
    document.getElementById("searchBtn").addEventListener("click", applyFilter);
    document.getElementById("filterBtn").addEventListener("click", applyFilter);
    document.getElementById("resetFilterBtn").addEventListener("click", () => {
        searchInput.value = writerInput.value = yearInput.value = categorySelect.value = "";
        applyFilter();
    });
    document.getElementById("addBookBtn").addEventListener("click", () => {
        const panel = document.getElementById("addBookPanel");
        panel.style.display = panel.style.display === "none" ? "block" : "none";
    });
    document.getElementById("cancelAddBookBtn").addEventListener("click", () => {
        document.getElementById("addBookPanel").style.display = "none";
    });
</script>
</body>
</html>
