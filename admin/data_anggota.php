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

// Deteksi nama kolom ID pada tabel 'anggota'
$idCol = "id_anggota";
if ($colRes = $conn->query("SHOW COLUMNS FROM anggota LIKE 'id_anggota'")) {
    if ($colRes->num_rows === 0) {
        $idCol = "id";
    }
    $colRes->free();
}

// Proses Edit Anggota
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "edit_member") {
    $idAnggota = (int) ($_POST["id_anggota"] ?? 0);
    $nama = trim($_POST["nama"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $profesi = trim($_POST["profesi"] ?? "Siswa");
    $status = trim($_POST["status"] ?? "Aktif");

    if ($idAnggota <= 0 || $nama === "" || $email === "") {
        $pesan = "ID, nama, dan email wajib diisi.";
        $tipePesan = "error";
    } else {
        // Cek apakah kolom Role atau Profesi ada di tabel anggota
        $hasRole = false;
        $hasProfesi = false;
        $hasStatus = false;

        if ($c1 = $conn->query("SHOW COLUMNS FROM anggota LIKE 'Role'")) {
            $hasRole = $c1->num_rows > 0;
            $c1->free();
        }
        if ($c2 = $conn->query("SHOW COLUMNS FROM anggota LIKE 'Profesi'")) {
            $hasProfesi = $c2->num_rows > 0;
            $c2->free();
        }
        if ($c3 = $conn->query("SHOW COLUMNS FROM anggota LIKE 'Status'")) {
            $hasStatus = $c3->num_rows > 0;
            $c3->free();
        }

        $sets = ["Nama = ?", "Email = ?"];
        $types = "ss";
        $params = [$nama, $email];

        if ($hasProfesi) {
            $sets[] = "Profesi = ?";
            $types .= "s";
            $params[] = $profesi;
        } elseif ($hasRole) {
            $sets[] = "Role = ?";
            $types .= "s";
            $params[] = strtolower($profesi);
        }

        if ($hasStatus) {
            $sets[] = "Status = ?";
            $types .= "s";
            $params[] = $status;
        }

        $types .= "i";
        $params[] = $idAnggota;

        $sql = "UPDATE anggota SET " . implode(", ", $sets) . " WHERE {$idCol} = ?";
        $stmt = $conn->prepare($sql);

        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            if ($stmt->execute()) {
                $pesan = "Data anggota berhasil diperbarui.";
                $tipePesan = "success";
            } else {
                $pesan = "Gagal memperbarui data anggota: " . $stmt->error;
                $tipePesan = "error";
            }
            $stmt->close();
        } else {
            $pesan = "Query update anggota gagal disiapkan.";
            $tipePesan = "error";
        }
    }
}

// Proses Hapus Anggota
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "delete_member") {
    $idAnggota = (int) ($_POST["id_anggota"] ?? 0);

    if ($idAnggota <= 0) {
        $pesan = "ID anggota tidak valid.";
        $tipePesan = "error";
    } elseif ($idAnggota === (int) $_SESSION["id_anggota"]) {
        $pesan = "Anda tidak dapat menghapus akun yang sedang digunakan login.";
        $tipePesan = "error";
    } else {
        $stmt = $conn->prepare("DELETE FROM anggota WHERE {$idCol} = ?");
        if ($stmt) {
            $stmt->bind_param("i", $idAnggota);
            if ($stmt->execute()) {
                $pesan = "Data anggota berhasil dihapus.";
                $tipePesan = "success";
            } else {
                $pesan = "Gagal menghapus data anggota: " . $stmt->error;
                $tipePesan = "error";
            }
            $stmt->close();
        }
    }
}

// Ambil daftar anggota dari database
$members = [];
if ($res = $conn->query("SELECT * FROM anggota ORDER BY {$idCol} ASC")) {
    while ($row = $res->fetch_assoc()) {
        $rawId = $row[$idCol] ?? ($row["id_anggota"] ?? ($row["id"] ?? 0));
        $rawNama = $row["Nama"] ?? ($row["nama"] ?? "-");
        $rawEmail = $row["Email"] ?? ($row["email"] ?? "-");
        $rawProfesi = $row["Profesi"] ?? ($row["profesi"] ?? ($row["Role"] ?? ($row["role"] ?? "Siswa")));
        $rawStatus = $row["Status"] ?? ($row["status"] ?? "Aktif");

        $members[] = [
            "id" => (int) $rawId,
            "nama" => $rawNama,
            "email" => $rawEmail,
            "profesi" => ucfirst((string) $rawProfesi),
            "status" => ucfirst((string) $rawStatus)
        ];
    }
    $res->free();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Anggota - BookSpace</title>
    <link rel="stylesheet" href="data_anggota.css">
    <style>
        .alert-box {
            padding: 12px 16px;
            border-radius: 8px;
            margin: 14px 0;
            font-size: 14px;
        }
        .alert-success { background: #dcfce7; color: #166534; }
        .alert-error { background: #fee2e2; color: #991b1b; }
        .alert-info { background: #e0f2fe; color: #075985; }
    </style>
</head>
<body>

    <div class="container">

        <!-- Menu Navigasi Admin -->
        <aside class="sidebar">
            <h2>BookSpace</h2>

            <nav>
                <a href="dashboard_admin.php">Dashboard</a>
                <a href="data_buku.php">Buku</a>
                <a href="data_anggota.php" class="active">Anggota</a>
                <a href="peminjaman.php">Status Peminjaman</a>
                <a href="laporan.php">Laporan</a>
                <a href="logout.php">Log Out</a>
            </nav>
        </aside>

        <!-- Konten Data Anggota -->
        <main class="main-content">

            <h1>Data Anggota</h1>
            <p>Kelola informasi anggota perpustakaan BookSpace.</p>

            <?php if ($pesan !== ""): ?>
                <div class="alert-box alert-<?= htmlspecialchars($tipePesan) ?>">
                    <?= htmlspecialchars($pesan) ?>
                </div>
            <?php endif; ?>

            <!-- Tabel Anggota -->
            <section class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nama</th>
                            <th>Email</th>
                            <th>Profesi</th>
                            <th>Status</th>
                            <th>Edit</th>
                            <th>Hapus</th>
                        </tr>
                    </thead>
                    <tbody id="memberTableBody">
                        <?php if (count($members) > 0): ?>
                            <?php foreach ($members as $member): ?>
                                <?php
                                $isAktif = strtolower($member["status"]) === "aktif";
                                $statusClass = $isAktif ? "status-aktif" : "status-nonaktif";
                                ?>
                                <tr>
                                    <td><?= $member["id"] ?></td>
                                    <td><?= htmlspecialchars($member["nama"]) ?></td>
                                    <td><?= htmlspecialchars($member["email"]) ?></td>
                                    <td><?= htmlspecialchars($member["profesi"]) ?></td>
                                    <td><span class="<?= $statusClass ?>"><?= htmlspecialchars($member["status"]) ?></span></td>
                                    <td>
                                        <button
                                            type="button"
                                            class="edit-btn"
                                            data-id="<?= $member["id"] ?>"
                                            data-nama="<?= htmlspecialchars($member["nama"], ENT_QUOTES) ?>"
                                            data-email="<?= htmlspecialchars($member["email"], ENT_QUOTES) ?>"
                                            data-profesi="<?= htmlspecialchars($member["profesi"], ENT_QUOTES) ?>"
                                            data-status="<?= htmlspecialchars($member["status"], ENT_QUOTES) ?>"
                                        >Edit</button>
                                    </td>
                                    <td>
                                        <form method="POST" action="" style="display: inline;" onsubmit="return confirm('Apakah kamu yakin ingin menghapus anggota <?= htmlspecialchars($member["nama"], ENT_QUOTES) ?>?');">
                                            <input type="hidden" name="action" value="delete_member">
                                            <input type="hidden" name="id_anggota" value="<?= $member["id"] ?>">
                                            <button type="submit" class="delete-btn">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 20px;">Belum ada data anggota.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>

        </main>
    </div>

    <!-- Form Edit Anggota -->
    <div class="modal" id="editModal">
        <div class="modal-content">
            <h2>Edit Data Anggota</h2>

            <form id="editForm" method="POST" action="">
                <input type="hidden" name="action" value="edit_member">

                <label for="editId">ID Anggota</label>
                <input type="text" id="editId" name="id_anggota" readonly>

                <label for="editNama">Nama</label>
                <input type="text" id="editNama" name="nama" required>

                <label for="editEmail">Email</label>
                <input type="email" id="editEmail" name="email" required>

                <label for="editProfesi">Profesi / Role</label>
                <select id="editProfesi" name="profesi">
                    <option value="Siswa">Siswa</option>
                    <option value="Mahasiswa">Mahasiswa</option>
                    <option value="Pelajar">Pelajar</option>
                    <option value="Admin">Admin</option>
                    <option value="Umum">Umum</option>
                </select>

                <label for="editStatus">Status</label>
                <select id="editStatus" name="status">
                    <option value="Aktif">Aktif</option>
                    <option value="Nonaktif">Nonaktif</option>
                </select>

                <div class="modal-buttons">
                    <button type="submit" class="save-btn">Simpan</button>
                    <button type="button" class="cancel-btn" id="closeModal">Batal</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const editModal = document.getElementById("editModal");
        const closeModal = document.getElementById("closeModal");

        document.querySelectorAll(".edit-btn").forEach(button => {
            button.addEventListener("click", function () {
                document.getElementById("editId").value = this.dataset.id || "";
                document.getElementById("editNama").value = this.dataset.nama || "";
                document.getElementById("editEmail").value = this.dataset.email || "";

                const profesiSelect = document.getElementById("editProfesi");
                const profesiVal = this.dataset.profesi || "Siswa";
                const hasProfesiOption = Array.from(profesiSelect.options).some(
                    opt => opt.value.toLowerCase() === profesiVal.toLowerCase()
                );
                if (!hasProfesiOption && profesiVal) {
                    const extraOpt = document.createElement("option");
                    extraOpt.value = profesiVal;
                    extraOpt.textContent = profesiVal;
                    profesiSelect.appendChild(extraOpt);
                }
                profesiSelect.value = profesiVal;

                const statusSelect = document.getElementById("editStatus");
                const statusVal = this.dataset.status || "Aktif";
                statusSelect.value = statusVal.toLowerCase() === "nonaktif" ? "Nonaktif" : "Aktif";

                editModal.style.display = "flex";
            });
        });

        closeModal.addEventListener("click", function () {
            editModal.style.display = "none";
        });

        editModal.addEventListener("click", function (event) {
            if (event.target === editModal) {
                editModal.style.display = "none";
            }
        });
    </script>

</body>
</html>