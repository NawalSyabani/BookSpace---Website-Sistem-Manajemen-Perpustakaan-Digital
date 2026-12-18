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

function eAnggota($val): string {
    return htmlspecialchars((string) $val, ENT_QUOTES, "UTF-8");
}

function flashAnggota(string $msg, string $type): void {
    $_SESSION["flash_anggota_pesan"] = $msg;
    $_SESSION["flash_anggota_tipe"]  = $type;
    header("Location: data_anggota.php");
    exit;
}

$pesan = $_SESSION["flash_anggota_pesan"] ?? "";
$tipePesan = $_SESSION["flash_anggota_tipe"] ?? "info";
unset($_SESSION["flash_anggota_pesan"], $_SESSION["flash_anggota_tipe"]);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = (string) ($_POST["csrf_token"] ?? "");
    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        flashAnggota("Token keamanan tidak valid.", "error");
    }

    $action = (string) ($_POST["action"] ?? "");
    $idAnggota = (int) ($_POST["id_anggota"] ?? 0);

    if ($action === "edit_member") {
        $nama     = trim((string) ($_POST["nama"] ?? ""));
        $email    = trim((string) ($_POST["email"] ?? ""));
        $username = trim((string) ($_POST["username"] ?? ""));
        $role     = strtolower(trim((string) ($_POST["role"] ?? "siswa")));
        if (!in_array($role, ["siswa", "admin"], true)) {
            $role = "siswa";
        }

        if ($idAnggota <= 0 || $nama === "" || $email === "" || $username === "") {
            flashAnggota("ID, nama, email, dan username wajib diisi.", "error");
        }

        $stmt = $conn->prepare(
            "UPDATE `anggota` SET `Nama` = ?, `Email` = ?, `Username` = ?, `Role` = ? WHERE `id_anggota` = ?"
        );
        if (!$stmt) {
            flashAnggota("Gagal menyiapkan query update anggota.", "error");
        }
        $stmt->bind_param("ssssi", $nama, $email, $username, $role, $idAnggota);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
            flashAnggota("Data anggota berhasil diperbarui.", "success");
        }
        flashAnggota("Gagal memperbarui data anggota.", "error");
    }

    if ($action === "delete_member") {
        if ($idAnggota <= 0) {
            flashAnggota("ID anggota tidak valid.", "error");
        }

        $conn->begin_transaction();
        try {
            $stmtPinjam = $conn->prepare("DELETE FROM `peminjaman` WHERE `id_anggota` = ?");
            if ($stmtPinjam) {
                $stmtPinjam->bind_param("i", $idAnggota);
                $stmtPinjam->execute();
                $stmtPinjam->close();
            }

            $stmtDel = $conn->prepare("DELETE FROM `anggota` WHERE `id_anggota` = ?");
            if (!$stmtDel) {
                throw new Exception("Gagal menyiapkan query hapus anggota.");
            }
            $stmtDel->bind_param("i", $idAnggota);
            $stmtDel->execute();
            $affected = $stmtDel->affected_rows;
            $stmtDel->close();

            if ($affected <= 0) {
                throw new Exception("Data anggota tidak ditemukan.");
            }
            $conn->commit();
            flashAnggota("Data anggota berhasil dihapus.", "success");
        } catch (Throwable $e) {
            $conn->rollback();
            flashAnggota("Gagal menghapus anggota: " . $e->getMessage(), "error");
        }
    }
}

$members = [];
$res = $conn->query("SELECT `id_anggota`, `Nama`, `Email`, `Username`, `Role` FROM `anggota` ORDER BY `id_anggota` ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $members[] = [
            "id"       => (int) ($row["id_anggota"] ?? 0),
            "nama"     => (string) ($row["Nama"] ?? "-"),
            "email"    => (string) ($row["Email"] ?? "-"),
            "username" => (string) ($row["Username"] ?? "-"),
            "role"     => (string) ($row["Role"] ?? "siswa"),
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
        .alert-box { padding: 12px 16px; border-radius: 8px; margin: 14px 0; font-size: 14px; }
        .alert-success { background: #dcfce7; color: #166534; }
        .alert-error { background: #fee2e2; color: #991b1b; }
        .alert-info { background: #e0f2fe; color: #075985; }
    </style>
</head>
<body>
<div class="container">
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

    <main class="main-content">
        <h1>Data Anggota</h1>
        <p>Kelola informasi anggota perpustakaan BookSpace (Total: <strong><?= count($members) ?></strong>).</p>

        <?php if ($pesan !== ""): ?>
            <div class="alert-box alert-<?= eAnggota($tipePesan) ?>"><?= eAnggota($pesan) ?></div>
        <?php endif; ?>

        <section class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>ID</th><th>Nama</th><th>Email</th><th>Username</th><th>Role</th><th>Edit</th><th>Hapus</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (count($members) > 0): ?>
                    <?php foreach ($members as $member): ?>
                        <tr>
                            <td><?= $member["id"] ?></td>
                            <td><?= eAnggota($member["nama"]) ?></td>
                            <td><?= eAnggota($member["email"]) ?></td>
                            <td><?= eAnggota($member["username"]) ?></td>
                            <td><span class="status-aktif"><?= eAnggota($member["role"]) ?></span></td>
                            <td>
                                <button type="button" class="edit-btn"
                                        data-id="<?= $member["id"] ?>"
                                        data-nama="<?= eAnggota($member["nama"]) ?>"
                                        data-email="<?= eAnggota($member["email"]) ?>"
                                        data-username="<?= eAnggota($member["username"]) ?>"
                                        data-role="<?= eAnggota($member["role"]) ?>">Edit</button>
                            </td>
                            <td>
                                <form method="POST" action="data_anggota.php" style="display:inline;" onsubmit="return confirm('Hapus anggota <?= eAnggota($member["nama"]) ?> beserta riwayat peminjamannya?');">
                                    <input type="hidden" name="csrf_token" value="<?= eAnggota($_SESSION["csrf_token"]) ?>">
                                    <input type="hidden" name="action" value="delete_member">
                                    <input type="hidden" name="id_anggota" value="<?= $member["id"] ?>">
                                    <button type="submit" class="delete-btn">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="7" style="text-align:center;padding:20px;">Belum ada data anggota.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </section>
    </main>
</div>

<div class="modal" id="editModal">
    <div class="modal-content">
        <h2>Edit Data Anggota</h2>
        <form id="editForm" method="POST" action="data_anggota.php">
            <input type="hidden" name="csrf_token" value="<?= eAnggota($_SESSION["csrf_token"]) ?>">
            <input type="hidden" name="action" value="edit_member">
            <input type="hidden" id="editIdHidden" name="id_anggota">

            <label for="editIdView">ID Anggota</label>
            <input type="text" id="editIdView" readonly>

            <label for="editNama">Nama</label>
            <input type="text" id="editNama" name="nama" required>

            <label for="editEmail">Email</label>
            <input type="email" id="editEmail" name="email" required>

            <label for="editUsername">Username</label>
            <input type="text" id="editUsername" name="username" required>

            <label for="editRole">Role</label>
            <select id="editRole" name="role">
                <option value="siswa">siswa</option>
                <option value="admin">admin</option>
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
    document.querySelectorAll(".edit-btn").forEach(btn => {
        btn.addEventListener("click", () => {
            document.getElementById("editIdHidden").value = btn.dataset.id || "";
            document.getElementById("editIdView").value = btn.dataset.id || "";
            document.getElementById("editNama").value = btn.dataset.nama || "";
            document.getElementById("editEmail").value = btn.dataset.email || "";
            document.getElementById("editUsername").value = btn.dataset.username || "";
            document.getElementById("editRole").value = (btn.dataset.role || "siswa").toLowerCase() === "admin" ? "admin" : "siswa";
            editModal.style.display = "flex";
        });
    });
    document.getElementById("closeModal").addEventListener("click", () => editModal.style.display = "none");
    editModal.addEventListener("click", e => { if (e.target === editModal) editModal.style.display = "none"; });
</script>
</body>
</html>
