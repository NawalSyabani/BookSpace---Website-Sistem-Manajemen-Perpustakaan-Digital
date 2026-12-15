<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

if (!isset($_SESSION["id_anggota"]) || strtolower($_SESSION["role"] ?? "") !== "siswa") {
    header("Location: login.php");
    exit;
}

$idAnggota = (int) $_SESSION["id_anggota"];

// Proses simpan peminjaman dari modal form ke tabel peminjaman
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["aksi"] ?? "") === "pinjam_modal") {
    header("Content-Type: application/json; charset=UTF-8");

    $idBukuPost   = (int) ($_POST["id_buku"] ?? 0);
    $judulDipilih = trim($_POST["judul_buku"] ?? "");
    $tglPinjam    = trim($_POST["tanggal_peminjaman"] ?? "");
    $tglKembali   = trim($_POST["tanggal_kembali"] ?? "");

    if (($idBukuPost <= 0 && $judulDipilih === "") || $tglPinjam === "" || $tglKembali === "") {
        echo json_encode(["ok" => false, "message" => "Lengkapi tanggal peminjaman dan pengembalian."]);
        exit;
    }

    if ($tglKembali < $tglPinjam) {
        echo json_encode(["ok" => false, "message" => "Tanggal pengembalian tidak boleh lebih awal dari tanggal peminjaman."]);
        exit;
    }

    $diffDays = (strtotime($tglKembali) - strtotime($tglPinjam)) / 86400;
    if ($diffDays > 7) {
        echo json_encode(["ok" => false, "message" => "Durasi peminjaman maksimal 7 hari."]);
        exit;
    }

    // Cari id_buku berdasarkan id_buku atau Judul_Buku / Judul di tabel buku
    $idBuku = 0;
    if ($idBukuPost > 0) {
        $stmtBuku = $conn->prepare("SELECT id_buku FROM buku WHERE id_buku = ? LIMIT 1");
        if ($stmtBuku) {
            $stmtBuku->bind_param("i", $idBukuPost);
            $stmtBuku->execute();
            $resBuku = $stmtBuku->get_result();
            if ($resBuku && $rowBuku = $resBuku->fetch_assoc()) {
                $idBuku = (int) $rowBuku["id_buku"];
            }
            $stmtBuku->close();
        }
    }

    if ($idBuku <= 0 && $judulDipilih !== "") {
        $stmtBuku = $conn->prepare("SELECT id_buku FROM buku WHERE LOWER(TRIM(Judul_Buku)) = LOWER(?) LIMIT 1");
        if ($stmtBuku) {
            $stmtBuku->bind_param("s", $judulDipilih);
            $stmtBuku->execute();
            $resBuku = $stmtBuku->get_result();
            if ($resBuku && $rowBuku = $resBuku->fetch_assoc()) {
                $idBuku = (int) $rowBuku["id_buku"];
            }
            $stmtBuku->close();
        }
    }

    if ($idBuku <= 0) {
        echo json_encode([
            "ok" => false,
            "message" => "Buku belum terdaftar di tabel buku database."
        ]);
        exit;
    }

    // Cek apakah buku sedang berstatus Dipinjam
    $stmtCek = $conn->prepare("SELECT id_peminjaman FROM peminjaman WHERE id_buku = ? AND LOWER(TRIM(Status)) = 'dipinjam' LIMIT 1");
    $stmtCek->bind_param("i", $idBuku);
    $stmtCek->execute();
    $resCek = $stmtCek->get_result();
    if ($resCek && $resCek->num_rows > 0) {
        $stmtCek->close();
        echo json_encode(["ok" => false, "message" => "Buku ini sedang dipinjam."]);
        exit;
    }
    $stmtCek->close();

    $statusAwal = "Dipinjam";
    $stmtIns = $conn->prepare(
        "INSERT INTO peminjaman (id_buku, id_anggota, Tanggal_Peminjaman, Tanggal_Kembali, Status)
         VALUES (?, ?, ?, ?, ?)"
    );
    $stmtIns->bind_param("iisss", $idBuku, $idAnggota, $tglPinjam, $tglKembali, $statusAwal);

    if ($stmtIns->execute()) {
        $stmtIns->close();
        echo json_encode(["ok" => true, "message" => "Peminjaman berhasil dikonfirmasi! Cek menu Peminjaman untuk mengelola buku."]);
    } else {
        $stmtIns->close();
        echo json_encode(["ok" => false, "message" => "Gagal menyimpan peminjaman ke database."]);
    }
    exit;
}

// Ambil id_buku / judul buku yang saat ini berstatus 'Dipinjam'
$borrowedIds = [];
$borrowedTitles = [];
$qBorrowed = $conn->query("
    SELECT DISTINCT p.id_buku, LOWER(TRIM(b.Judul_Buku)) AS judul_lower
    FROM peminjaman p
    INNER JOIN buku b ON p.id_buku = b.id_buku
    WHERE LOWER(TRIM(p.Status)) = 'dipinjam'
");
if ($qBorrowed) {
    while ($row = $qBorrowed->fetch_assoc()) {
        $borrowedIds[] = (int) $row["id_buku"];
        $borrowedTitles[] = (string) $row["judul_lower"];
    }
    $qBorrowed->free();
}

// Ambil seluruh buku langsung dari tabel 'buku' agar sinkron dengan admin/data_buku.php
$booksCatalog = [];
$coverClasses = ["cover-one", "cover-two", "cover-three", "cover-four", "cover-five", "cover-six"];
$icons = ["📕", "📗", "📘", "📙", "💻", "🏛️"];

$qBooks = $conn->query("SELECT * FROM `buku` ORDER BY `id_buku` ASC");
if ($qBooks) {
    $idx = 0;
    while ($row = $qBooks->fetch_assoc()) {
        $idBukuRow = (int) ($row["id_buku"] ?? ($row["id"] ?? 0));
        $titleRow = trim((string) ($row["Judul_Buku"] ?? ($row["judul_buku"] ?? ($row["Judul"] ?? ($row["judul"] ?? "Tanpa Judul")))));
        $authorRow = trim((string) ($row["Penulis"] ?? ($row["penulis"] ?? "Tidak Diketahui")));
        $categoryRow = trim((string) ($row["Kategori"] ?? ($row["kategori"] ?? "Umum")));
        $yearRow = trim((string) ($row["Tahun_Terbit"] ?? ($row["tahun_terbit"] ?? ($row["Tahun"] ?? ""))));
        $descRow = trim((string) ($row["Deskripsi"] ?? ($row["deskripsi"] ?? "")));

        $titleClean = $titleRow !== "" ? $titleRow : "Tanpa Judul";
        $authorClean = $authorRow !== "" ? $authorRow : "Tidak Diketahui";
        $categoryClean = ucfirst(strtolower($categoryRow !== "" ? $categoryRow : "Umum"));

        if ($descRow === "") {
            $descRow = $yearRow !== ""
                ? "Buku kategori {$categoryClean} karya {$authorClean} (terbit tahun {$yearRow})."
                : "Buku kategori {$categoryClean} karya {$authorClean}.";
        }

        $isBorrowed = in_array($idBukuRow, $borrowedIds, true)
            || in_array(strtolower($titleClean), $borrowedTitles, true);

        $booksCatalog[] = [
            "id_buku"     => $idBukuRow,
            "title"       => $titleClean,
            "author"      => $authorClean,
            "year"        => $yearRow,
            "category"    => $categoryClean,
            "coverClass"  => $coverClasses[$idx % count($coverClasses)],
            "icon"        => $icons[$idx % count($icons)],
            "description" => $descRow,
            "isBorrowed"  => $isBorrowed,
        ];
        $idx++;
    }
    $qBooks->free();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Katalog Buku - BookSpace</title>
    <link rel="stylesheet" href="katalog_buku.css">
</head>
<body>

    <!-- SIDEBAR -->
    <aside class="sidebar">
        <h2 class="logo">📚 BookSpace</h2>
        <ul class="menu">
            <li><a href="dashboard_siswa.php">🏠 Dashboard</a></li>
            <li class="active"><a href="katalog_buku.php">📖 Katalog Buku</a></li>
            <li><a href="peminjaman.php">📚 Peminjaman</a></li>
            <li><a href="riwayat.php">📋 Riwayat</a></li>
            <li><a href="profil.php">👤 Profil Saya</a></li>
        </ul>
        <a href="logout.php" class="logout">🚪 Keluar</a>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="main-content">
        <header class="header">
            <h1>Katalog Buku</h1>
            <p>Temukan buku favoritmu di BookSpace!</p>
        </header>

        <!-- SEARCH -->
        <section class="search-section">
            <input type="text" id="searchBook" placeholder="Cari judul buku atau penulis...">
        </section>

        <!-- CATEGORY -->
        <section class="category-section">
            <h2>Kategori Buku</h2>
            <div class="categories">
                <button class="category active" type="button">Semua</button>
                <button class="category" type="button">Novel</button>
                <button class="category" type="button">Pendidikan</button>
                <button class="category" type="button">Teknologi</button>
                <button class="category" type="button">Sejarah</button>
            </div>
        </section>

        <!-- BOOK LIST -->
        <section class="book-section">
            <h2>Daftar Buku</h2>
            <div class="book-container">
                <?php if (count($booksCatalog) > 0): ?>
                    <?php foreach ($booksCatalog as $book): ?>
                        <?php
                        $isBorrowed = !empty($book["isBorrowed"]);
                        $statusLabel = $isBorrowed ? "Dipinjam" : "Tersedia";
                        $statusClass = $isBorrowed ? "unavailable" : "available";
                        ?>
                        <div
                            class="book-card"
                            data-id="<?= (int) $book["id_buku"] ?>"
                            data-category="<?= htmlspecialchars($book["category"]) ?>"
                            data-year="<?= htmlspecialchars($book["year"]) ?>"
                            data-description="<?= htmlspecialchars($book["description"]) ?>"
                        >
                            <div class="book-cover <?= htmlspecialchars($book["coverClass"]) ?>"><?= $book["icon"] ?></div>
                            <h3><?= htmlspecialchars($book["title"]) ?></h3>
                            <p><?= htmlspecialchars($book["author"]) ?></p>
                            <span class="<?= $statusClass ?>"><?= $statusLabel ?></span>
                            <button type="button">Detail Buku</button>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p>Belum ada buku yang tersedia di katalog.</p>
                <?php endif; ?>
            </div>

            <p id="emptyMessage" class="empty-message" style="display: none;">
                Buku tidak ditemukan. Coba kata kunci atau kategori lain.
            </p>
        </section>
    </main>

    <!-- DETAIL BUKU POPUP -->
    <div id="bookModal" class="modal">
        <div class="modal-content">
            <span class="close-modal">&times;</span>
            <h2 id="modalTitle">Judul Buku</h2>
            <p id="modalAuthor">Penulis</p>
            <p id="modalCategory">Kategori</p>
            <p id="modalStatus">Status</p>
            <p id="modalDescription">Deskripsi Buku</p>
            <button id="borrowButton" class="borrow-button" type="button">
                📚 Pinjam Buku
            </button>
        </div>
    </div>

    <!-- FORM PEMINJAMAN -->
    <div id="borrowModal" class="modal">
        <div class="modal-content">
            <span class="close-borrow">&times;</span>
            <h2>Formulir Peminjaman</h2>
            <p id="borrowBookTitle"></p>

            <form id="borrowForm">
                <label for="borrowDate">Tanggal Peminjaman</label>
                <input type="date" id="borrowDate" required>

                <label for="returnDate">Tanggal Pengembalian (Maks. 7 hari)</label>
                <input type="date" id="returnDate" required>

                <button type="submit" class="borrow-button">
                    Konfirmasi Peminjaman
                </button>
            </form>
        </div>
    </div>

    <script>
        const MAX_LOAN_DAYS = 7;

        const searchBook = document.getElementById("searchBook");
        const bookCards = document.querySelectorAll(".book-card");
        const categories = document.querySelectorAll(".category");
        const emptyMessage = document.getElementById("emptyMessage");

        let activeCategory = "Semua";
        let selectedBook = null;

        function filterBooks() {
            const keyword = searchBook.value.toLowerCase().trim();
            let visibleCount = 0;

            bookCards.forEach(function(book) {
                const title = book.querySelector("h3").textContent.toLowerCase();
                const author = book.querySelector("p").textContent.toLowerCase();
                const category = (book.dataset.category || "").toLowerCase();

                const matchSearch = title.includes(keyword) || author.includes(keyword);
                const matchCategory = activeCategory.toLowerCase() === "semua" || category === activeCategory.toLowerCase();

                if (matchSearch && matchCategory) {
                    book.style.display = "block";
                    visibleCount++;
                } else {
                    book.style.display = "none";
                }
            });

            emptyMessage.style.display = visibleCount === 0 ? "block" : "none";
        }

        searchBook.addEventListener("input", filterBooks);

        categories.forEach(function(button) {
            button.addEventListener("click", function() {
                categories.forEach(cat => cat.classList.remove("active"));
                button.classList.add("active");
                activeCategory = button.textContent.trim();
                filterBooks();
            });
        });

        const bookModal = document.getElementById("bookModal");
        const closeModal = document.querySelector(".close-modal");
        const borrowButton = document.getElementById("borrowButton");

        bookCards.forEach(function(book) {
            const detailButton = book.querySelector("button");

            detailButton.addEventListener("click", function() {
                const idBuku = Number(book.dataset.id || 0);
                const title = book.querySelector("h3").textContent.trim();
                const author = book.querySelector("p").textContent.trim();
                const category = book.dataset.category;
                const description = book.dataset.description;
                const status = book.querySelector("span").textContent.trim();

                selectedBook = { id_buku: idBuku, title, author, category, description, status };

                document.getElementById("modalTitle").textContent = title;
                document.getElementById("modalAuthor").textContent = "Penulis: " + author;
                document.getElementById("modalCategory").textContent = "Kategori: " + category;
                document.getElementById("modalStatus").textContent = "Status: " + status;
                document.getElementById("modalDescription").textContent = description;

                if (status === "Dipinjam") {
                    borrowButton.disabled = true;
                    borrowButton.textContent = "Buku Sedang Dipinjam";
                } else {
                    borrowButton.disabled = false;
                    borrowButton.textContent = "📚 Pinjam Buku";
                }

                bookModal.style.display = "flex";
            });
        });

        closeModal.addEventListener("click", () => bookModal.style.display = "none");

        const borrowModal = document.getElementById("borrowModal");
        const closeBorrow = document.querySelector(".close-borrow");
        const borrowForm = document.getElementById("borrowForm");
        const borrowDateInput = document.getElementById("borrowDate");
        const returnDateInput = document.getElementById("returnDate");

        borrowButton.addEventListener("click", function() {
            if (!selectedBook) return;

            const today = new Date().toISOString().split("T")[0];
            borrowDateInput.value = today;
            returnDateInput.value = "";

            document.getElementById("borrowBookTitle").textContent = "Buku: " + selectedBook.title;
            bookModal.style.display = "none";
            borrowModal.style.display = "flex";
        });

        closeBorrow.addEventListener("click", () => borrowModal.style.display = "none");

        borrowForm.addEventListener("submit", async function(event) {
            event.preventDefault();

            const borrowDate = borrowDateInput.value;
            const returnDate = returnDateInput.value;

            if (returnDate < borrowDate) {
                alert("Tanggal pengembalian tidak boleh lebih awal dari tanggal peminjaman!");
                return;
            }

            const start = new Date(borrowDate);
            const end = new Date(returnDate);
            const diffDays = Math.round((end - start) / (1000 * 60 * 60 * 24));

            if (diffDays > MAX_LOAN_DAYS) {
                alert(`Durasi peminjaman maksimal ${MAX_LOAN_DAYS} hari.`);
                return;
            }

            const formData = new URLSearchParams();
            formData.append("aksi", "pinjam_modal");
            formData.append("id_buku", String(selectedBook.id_buku || 0));
            formData.append("judul_buku", selectedBook.title);
            formData.append("tanggal_peminjaman", borrowDate);
            formData.append("tanggal_kembali", returnDate);

            try {
                const resp = await fetch("katalog_buku.php", {
                    method: "POST",
                    headers: { "Content-Type": "application/x-www-form-urlencoded" },
                    body: formData.toString()
                });
                const result = await resp.json();

                alert(result.message);

                if (result.ok) {
                    borrowForm.reset();
                    borrowModal.style.display = "none";
                    window.location.reload();
                }
            } catch (err) {
                alert("Terjadi kesalahan saat menghubungi server.");
            }
        });

        window.addEventListener("click", function(event) {
            if (event.target === bookModal) {
                bookModal.style.display = "none";
            }
            if (event.target === borrowModal) {
                borrowModal.style.display = "none";
            }
        });
    </script>

</body>
</html>