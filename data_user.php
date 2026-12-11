<?php
require_once __DIR__ . '/login/auth.php';
require_login();
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/koneksi.php';

if ($requestMethod === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        die('Permintaan tidak valid. Muat ulang halaman dan coba lagi.');
    }

    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) {
        http_response_code(400);
        die('ID pengguna tidak valid.');
    }

    $delete = mysqli_prepare($koneksi, 'DELETE FROM tugas1 WHERE id = ?');
    if (!$delete) {
        die('Gagal menyiapkan penghapusan data: ' . mysqli_error($koneksi));
    }

    mysqli_stmt_bind_param($delete, 'i', $id);
    if (!mysqli_stmt_execute($delete)) {
        die('Gagal menghapus data: ' . mysqli_stmt_error($delete));
    }

    mysqli_stmt_close($delete);
    header('Location: data_user.php');
    exit;
}

$search = trim($_GET['search'] ?? '');
if ($search !== '') {
    $pattern = '%' . $search . '%';
    $query = mysqli_prepare(
        $koneksi,
        'SELECT id, nama, username, email, `password`, `update`
         FROM tugas1
         WHERE nama LIKE ? OR username LIKE ? OR email LIKE ?
         ORDER BY id ASC'
    );
    if (!$query) {
        die('Gagal menyiapkan pencarian pengguna: ' . mysqli_error($koneksi));
    }
    mysqli_stmt_bind_param($query, 'sss', $pattern, $pattern, $pattern);
    if (!mysqli_stmt_execute($query)) {
        die('Gagal mencari pengguna: ' . mysqli_stmt_error($query));
    }
    $result = mysqli_stmt_get_result($query);
} else {
    $result = mysqli_query(
        $koneksi,
        'SELECT id, nama, username, email, `password`, `update` FROM tugas1 ORDER BY id ASC'
    );
}

if (!$result) {
    die('Query gagal: ' . mysqli_error($koneksi));
}

$users = [];
while ($row = mysqli_fetch_assoc($result)) {
    $users[] = $row;
}
mysqli_free_result($result);
if (isset($query) && $query instanceof mysqli_stmt) {
    mysqli_stmt_close($query);
}
$totalPengguna = count($users);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <title>Data Pengguna</title>
    <style>
        body { font-family: 'DM Sans', sans-serif; }
        .soft-scrollbar::-webkit-scrollbar { height: 8px; }
        .soft-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 999px; }
    </style>
</head>
<body class="min-h-screen bg-[#f5f7fb] text-slate-900 antialiased">
    <div class="min-h-screen lg:grid lg:grid-cols-[290px_minmax(0,1fr)]">
        <aside class="fixed inset-y-0 left-0 z-20 hidden w-[290px] flex-col border-r border-slate-200 bg-white lg:flex">
            <div class="flex h-[76px] items-center gap-3 border-b border-slate-200 px-6">
                <div class="grid h-10 w-10 place-items-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-lg font-bold text-white">D</div>
                <span class="text-lg font-bold text-slate-950">Datacoding</span>
            </div>
            <nav class="px-6 py-6">
                <p class="mb-3 text-xs font-semibold uppercase tracking-widest text-slate-400">Menu</p>
                <div class="space-y-2">
                    <a href="data_user.php" class="block rounded-lg px-4 py-3 text-sm font-semibold text-slate-600 hover:bg-slate-50">Dashboard</a>
                    <a href="data_user.php" class="block rounded-lg bg-indigo-50 px-4 py-3 text-sm font-semibold text-indigo-600">Data Pengguna</a>
                    <a href="buku/buku.php" class="block rounded-lg px-4 py-3 text-sm font-semibold text-slate-600 hover:bg-slate-50">Data Buku</a>
                    <a href="peminjaman/peminjaman.php" class="block rounded-lg px-4 py-3 text-sm font-semibold text-slate-600 hover:bg-slate-50">Data Peminjaman</a>
                </div>
            </nav>
        </aside>

        <div class="lg:col-start-2">
            <header class="flex h-[76px] items-center justify-between border-b border-slate-200 bg-white px-5 sm:px-8">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Datacoding</p>
                    <p class="mt-0.5 font-bold text-slate-900">Dashboard</p>
                </div>
                <div class="flex items-center gap-3">
                    <div class="rounded-full bg-indigo-50 px-4 py-2 text-sm font-bold text-indigo-600">
                        <?= htmlspecialchars($_SESSION['nama'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                    <a href="login/logout.php"
                       class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50">
                        Logout
                    </a>
                </div>
            </header>

            <main class="px-5 py-8 sm:px-8 lg:px-10">
                <div class="mb-7 flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p class="text-sm font-semibold text-indigo-600">Manajemen</p>
                        <h1 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Data Pengguna</h1>
                        <p class="mt-2 text-sm text-slate-500">Kelola akun pengguna dan informasi pendaftarannya.</p>
                    </div>
                    <a href="tambah_user.php"
                       onclick="window.open(this.href, 'tambahPengguna', 'width=760,height=820,resizable=yes,scrollbars=yes'); return false;"
                       class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-indigo-100 transition hover:bg-indigo-700">
                        <span class="text-lg leading-none">+</span> Tambah Pengguna
                    </a>
                </div>

                <section class="mb-5 grid gap-4 sm:grid-cols-3">
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-500"><?= $search === '' ? 'Total Pengguna' : 'Hasil Pencarian'; ?></p>
                        <p class="mt-2 text-3xl font-bold text-slate-950"><?= $totalPengguna; ?></p>
                    </div>
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-500">Status Data</p>
                        <p class="mt-3 flex items-center gap-2 text-sm font-bold text-slate-950"><span class="h-2.5 w-2.5 rounded-full bg-emerald-500"></span>Database aktif</p>
                    </div>
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-500">Tindakan</p>
                        <p class="mt-3 text-sm font-bold text-slate-950">Tambah · Edit · Hapus</p>
                    </div>
                </section>

                <section class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-[0_10px_35px_rgba(15,23,42,.06)]">
                    <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <h2 class="font-bold text-slate-950">Daftar Akun</h2>
                        <form method="get" class="sm:w-72">
                            <label for="search" class="sr-only">Cari pengguna</label>
                            <input id="search" name="search" type="search" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>"
                                   placeholder="Cari nama, username, atau email..."
                                   class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-400 focus:bg-white focus:ring-4 focus:ring-indigo-100">
                        </form>
                    </div>

                    <div class="soft-scrollbar overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="border-b border-slate-100 bg-slate-50/80 text-xs font-bold uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th class="px-6 py-4">Pengguna</th>
                                    <th class="px-5 py-4">Username</th>
                                    <th class="px-5 py-4">Email</th>
                                    <th class="px-5 py-4">Password</th>
                                    <th class="px-5 py-4">Terdaftar</th>
                                    <th class="px-6 py-4 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if ($users): ?>
                                    <?php foreach ($users as $index => $row): ?>
                                        <?php
                                            $namaAsli = trim($row['nama'] ?? '');
                                            $nama = htmlspecialchars($namaAsli !== '' ? $namaAsli : 'Pengguna #' . $row['id'], ENT_QUOTES, 'UTF-8');
                                            $username = htmlspecialchars($row['username'] ?? '', ENT_QUOTES, 'UTF-8');
                                            $email = htmlspecialchars($row['email'] ?? '', ENT_QUOTES, 'UTF-8');
                                            $initial = mb_substr($namaAsli !== '' ? $namaAsli : ($row['username'] ?? 'U'), 0, 1, 'UTF-8');
                                            $initial = htmlspecialchars(strtoupper($initial ?: 'U'), ENT_QUOTES, 'UTF-8');
                                        ?>
                                        <tr class="transition hover:bg-indigo-50/40">
                                            <td class="px-6 py-4">
                                                <div class="flex items-center gap-3">
                                                    <div class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-gradient-to-br from-indigo-500 to-violet-600 text-sm font-bold text-white"><?= $initial; ?></div>
                                                    <div>
                                                        <p class="font-bold text-slate-900"><?= $nama; ?></p>
                                                        <p class="mt-0.5 text-xs text-slate-400">Pengguna #<?= $index + 1; ?></p>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="whitespace-nowrap px-5 py-4"><span class="rounded-md bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600"><?= $username; ?></span></td>
                                            <td class="whitespace-nowrap px-5 py-4 text-slate-600"><?= $email; ?></td>
                                            <td class="px-5 py-4">
                                                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                                    <?= !empty($row['password']) ? 'Terlindungi' : 'Belum diatur'; ?>
                                                </span>
                                            </td>
                                            <td class="whitespace-nowrap px-5 py-4 text-slate-500"><?= htmlspecialchars($row['update'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="px-6 py-4">
                                                <div class="flex justify-end gap-2">
                                                    <a href="edit_user.php?id=<?= (int) $row['id']; ?>"
                                                       onclick="window.open(this.href, 'editPengguna', 'width=760,height=820,resizable=yes,scrollbars=yes'); return false;"
                                                       class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-600 transition hover:border-indigo-200 hover:bg-indigo-50 hover:text-indigo-700"
                                                       title="Edit pengguna" aria-label="Edit <?= $nama; ?>">
                                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                                    </a>
                                                    <form method="post" class="inline" onsubmit="return confirm('Yakin ingin menghapus pengguna ini?');">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?= (int) $row['id']; ?>">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <button type="submit"
                                                                class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:border-red-200 hover:bg-red-50 hover:text-red-600"
                                                                title="Hapus pengguna" aria-label="Hapus <?= $nama; ?>">
                                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v5M14 11v5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="px-6 py-16 text-center">
                                            <p class="font-bold text-slate-700"><?= $search !== '' ? 'Pengguna tidak ditemukan' : 'Belum ada pengguna'; ?></p>
                                            <p class="mt-1 text-sm text-slate-400"><?= $search !== '' ? 'Coba kata kunci lain.' : 'Tambahkan pengguna pertama melalui tombol di atas.'; ?></p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
<?php mysqli_close($koneksi); ?>
