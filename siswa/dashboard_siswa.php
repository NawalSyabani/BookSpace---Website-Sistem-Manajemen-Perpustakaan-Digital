<?php
session_start();

// Cek apakah sudah login dan berperan sebagai siswa
if (!isset($_SESSION["id_anggota"]) || strtolower($_SESSION["role"] ?? "") !== "siswa") {
    header("Location: ../auth/index.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

$namaSiswa = $_SESSION["nama"] ?? "Pengguna";

// Nilai awal total koleksi buku (diupdate otomatis jika tabel 'buku' sudah tersedia)
$totalBooksCount = 250;
if ($resBooks = $conn->query("SELECT COUNT(*) AS total FROM buku")) {
    if ($row = $resBooks->fetch_assoc()) {
        $totalBooksCount = (int) $row["total"];
    }
    $resBooks->free();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - BookSpace</title>
    <link rel="stylesheet" href="dashboard_siswa.css">
</head>
<body>

    <!-- SIDEBAR -->
    <aside class="sidebar">
        <h2 class="logo">📚 BookSpace</h2>

        <ul class="menu">
            <li class="active"><a href="dashboard_siswa.php">🏠 Dashboard</a></li>
            <li><a href="katalog_buku.html">📖 Katalog Buku</a></li>
            <li><a href="peminjaman.php">📚 Peminjaman</a></li>
            <li><a href="riwayat.html">📋 Riwayat</a></li>
            <li><a href="profil.html">👤 Profil Saya</a></li>
        </ul>

        <a href="logout.php" class="logout">🚪 Keluar</a>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="main-content">

        <!-- HEADER -->
        <header class="header">
            <div>
                <h2>Dashboard</h2>
                <p>Selamat datang di BookSpace!</p>
            </div>

            <div class="profile">
                <span>👤</span>
                <div>
                    <h4><?= htmlspecialchars($namaSiswa) ?></h4>
                    <small>Anggota Perpustakaan</small>
                </div>
            </div>
        </header>

        <!-- SEARCH -->
        <section class="search-section">
            <input
                type="text"
                id="searchBook"
                placeholder="Cari judul buku atau penulis..."
            >
            <button type="button" onclick="searchBooks()">Cari Buku</button>
        </section>

        <!-- BANNER -->
        <section class="banner">
            <div>
                <h1>Temukan Dunia Baru Melalui Buku!</h1>
                <p>
                    Jelajahi berbagai koleksi buku menarik
                    dan tingkatkan pengetahuanmu bersama BookSpace.
                </p>
                <a href="katalog_buku.html" class="banner-button">
                    Jelajahi Buku
                </a>
            </div>
        </section>

        <!-- STATISTIK -->
        <section class="statistics">
            <div class="stat-card">
                <h3>📚</h3>
                <h2 id="totalBooksCount"><?= $totalBooksCount ?></h2>
                <p>Total Koleksi Buku</p>
            </div>

            <div class="stat-card">
                <h3>📖</h3>
                <h2 id="activeLoansCount">0</h2>
                <p>Buku Dipinjam</p>
            </div>

            <div class="stat-card">
                <h3>📋</h3>
                <h2 id="historyCount">0</h2>
                <p>Riwayat Peminjaman</p>
            </div>
        </section>

        <!-- KATEGORI -->
        <section class="category-section">
            <h2>Kategori Buku</h2>

            <div class="categories">
                <div class="category">📚 Novel</div>
                <div class="category">💻 Teknologi</div>
                <div class="category">🎓 Pendidikan</div>
                <div class="category">🌍 Sejarah</div>
                <div class="category">🔬 Sains</div>
            </div>
        </section>

        <!-- REKOMENDASI BUKU -->
        <section class="book-section" id="koleksi">
            <h2>Rekomendasi Buku</h2>

            <div class="book-container">
                <div class="book-card">
                    <div class="book-cover cover-one">
                        <h3>Laskar Pelangi</h3>
                    </div>
                    <h3>Laskar Pelangi</h3>
                    <p>Andrea Hirata</p>
                    <span class="available">Tersedia</span>
                    <button type="button" class="borrow-button">
                        Pinjam Buku
                    </button>
                </div>

                <div class="book-card">
                    <div class="book-cover cover-two">
                        <h3>Bumi Manusia</h3>
                    </div>
                    <h3>Bumi Manusia</h3>
                    <p>Pramoedya Ananta Toer</p>
                    <span class="available">Tersedia</span>
                    <button type="button" class="borrow-button">
                        Pinjam Buku
                    </button>
                </div>

                <div class="book-card">
                    <div class="book-cover cover-three">
                        <h3>Atomic Habits</h3>
                    </div>
                    <h3>Atomic Habits</h3>
                    <p>James Clear</p>
                    <span class="available">Tersedia</span>
                    <button type="button" class="borrow-button">
                        Pinjam Buku
                    </button>
                </div>

                <div class="book-card">
                    <div class="book-cover cover-four">
                        <h3>Negeri 5 Menara</h3>
                    </div>
                    <h3>Negeri 5 Menara</h3>
                    <p>Ahmad Fuadi</p>
                    <span class="available">Tersedia</span>
                    <button type="button" class="borrow-button">
                        Pinjam Buku
                    </button>
                </div>
            </div>
        </section>

    </main>

    <!-- JAVASCRIPT -->
    <script>
        const STORAGE_KEY = "bookspace_loans";

        function updateDashboardStats() {
            const raw = localStorage.getItem(STORAGE_KEY);
            const loans = raw ? JSON.parse(raw) : [];

            const activeCount = loans.filter(item => item.status === "Dipinjam").length;
            const returnedCount = loans.filter(item => item.status === "Dikembalikan").length;

            document.getElementById("activeLoansCount").textContent = activeCount;
            document.getElementById("historyCount").textContent = returnedCount;
        }

        function searchBooks() {
            const input = document.getElementById("searchBook").value.toLowerCase();
            const books = document.querySelectorAll(".book-card");

            books.forEach(function(book) {
                const text = book.innerText.toLowerCase();
                book.style.display = text.includes(input) ? "block" : "none";
            });
        }

        document.getElementById("searchBook")
            .addEventListener("input", searchBooks);

        document.querySelectorAll(".borrow-button")
            .forEach(function(button) {
                button.addEventListener("click", function() {
                    window.location.href = "katalog_buku.html";
                });
            });

        updateDashboardStats();
    </script>
</body>
</html>