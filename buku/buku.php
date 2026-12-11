<?php
require_once __DIR__ . '/../login/auth.php';
require_login();

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../koneksi.php';

$search = trim($_GET['search'] ?? '');
$books = [];

if ($search !== '') {
    $pattern = '%' . $search . '%';
    $query = mysqli_prepare(
        $koneksi,
        'SELECT books.id, books.title, books.author, books.total_copies,
                GREATEST(books.total_copies - (
                    SELECT COUNT(*) FROM loans WHERE loans.book_id = books.id AND loans.returned_at IS NULL
                ), 0) AS available_copies
         FROM books WHERE books.title LIKE ? OR books.author LIKE ? ORDER BY books.id DESC'
    );
    mysqli_stmt_bind_param($query, 'ss', $pattern, $pattern);
    mysqli_stmt_execute($query);
    $result = mysqli_stmt_get_result($query);
} else {
    $result = mysqli_query(
        $koneksi,
        'SELECT books.id, books.title, books.author, books.total_copies,
                GREATEST(books.total_copies - (
                    SELECT COUNT(*) FROM loans WHERE loans.book_id = books.id AND loans.returned_at IS NULL
                ), 0) AS available_copies
         FROM books ORDER BY books.id DESC'
    );
}

if (!$result) {
    http_response_code(500);
    die('Gagal mengambil data buku: ' . mysqli_error($koneksi));
}

while ($row = mysqli_fetch_assoc($result)) {
    $books[] = $row;
}

if (isset($query) && $query instanceof mysqli_stmt) {
    mysqli_stmt_close($query);
}
$totalCopies = array_sum(array_map(static function ($book) {
    return (int) $book['total_copies'];
}, $books));
$availableCopies = array_sum(array_map(static function ($book) {
    return (int) $book['available_copies'];
}, $books));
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
    <title>Data Buku</title>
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
                <a href="../data_user.php" class="flex items-center rounded-lg px-4 py-3 text-sm font-semibold text-slate-600 hover:bg-slate-50">
                    Dashboard
                </a>
                <a href="../data_user.php" class="flex items-center rounded-lg px-4 py-3 text-sm font-semibold text-slate-600 hover:bg-slate-50">
                    Data Pengguna
                </a>
                <a href="buku.php" class="flex items-center rounded-lg bg-indigo-50 px-4 py-3 text-sm font-semibold text-indigo-600">
                    Data Buku
                </a>
                <a href="../peminjaman/peminjaman.php" class="flex items-center rounded-lg px-4 py-3 text-sm font-semibold text-slate-600 hover:bg-slate-50">
                    Data Peminjaman
                </a>
            </div>
        </nav>
        </aside>

        <div class="lg:col-start-2">
        <header class="flex h-[76px] items-center justify-between border-b border-slate-200 bg-white px-5 sm:px-8">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Datacoding</p>
                <p class="mt-0.5 font-bold text-slate-900">Dashboard</p>
            </div>
            <div class="rounded-full bg-indigo-50 px-4 py-2 text-sm font-bold text-indigo-600">Admin</div>
        </header>

        <main class="px-5 py-8 sm:px-8 lg:px-10">
            <div class="mb-7 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold text-indigo-600">Koleksi</p>
                    <h1 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Data Buku</h1>
                    <p class="mt-2 text-sm text-slate-500">Kelola judul buku dan jumlah eksemplar yang tersedia untuk dipinjam.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <a href="../peminjaman/peminjaman.php" class="inline-flex items-center gap-2 rounded-xl border border-indigo-200 bg-white px-5 py-3 text-sm font-bold text-indigo-700 hover:bg-indigo-50">
                        Catat Peminjaman
                    </a>
                    <a href="tambah.php" class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-emerald-100 hover:bg-emerald-700">
                        <span class="text-lg leading-none">+</span> Tambah Buku
                    </a>
                </div>
            </div>

            <section class="mb-5 grid gap-4 sm:grid-cols-3">
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">Total Buku</p>
                    <p class="mt-2 text-3xl font-bold text-slate-950"><?= $totalCopies; ?></p>
                </div>
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">Eksemplar Tersedia</p>
                    <p class="mt-2 text-3xl font-bold text-slate-950"><?= $availableCopies; ?></p>
                </div>
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">Tindakan</p>
                    <p class="mt-3 text-sm font-bold text-slate-950">Tambah · Edit · Hapus</p>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-[0_10px_35px_rgba(15,23,42,.06)]">
                <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <h2 class="font-bold text-slate-950">Daftar Koleksi</h2>
                    <form method="get" class="sm:w-72">
                        <label for="search" class="sr-only">Cari buku</label>
                        <input id="search" name="search" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="Cari judul atau penulis..."
                               class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm outline-none placeholder:text-slate-400 focus:border-indigo-400 focus:bg-white focus:ring-4 focus:ring-indigo-100">
                    </form>
                </div>

                <div class="soft-scrollbar overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="border-b border-slate-100 bg-slate-50/80 text-xs font-bold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-6 py-4">No</th>
                                <th class="px-5 py-4">Judul Buku</th>
                                <th class="px-5 py-4">Penulis</th>
                                <th class="px-5 py-4">Tersedia / Total</th>
                                <th class="px-6 py-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if ($books): ?>
                                <?php foreach ($books as $index => $book): ?>
                                    <tr class="transition hover:bg-indigo-50/40">
                                        <td class="px-6 py-4 text-slate-500"><?= $index + 1; ?></td>
                                        <td class="px-5 py-4 font-bold text-slate-900"><?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="px-5 py-4 text-slate-600"><?= htmlspecialchars($book['author'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="whitespace-nowrap px-5 py-4 text-slate-600">
                                            <span class="font-semibold text-slate-900"><?= (int) $book['available_copies']; ?></span>
                                            / <?= (int) $book['total_copies']; ?> eksemplar
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="flex justify-end gap-2">
                                                <a href="edit.php?id=<?= (int) $book['id']; ?>"
                                                   class="inline-flex h-9 items-center rounded-lg border border-slate-200 px-3 text-xs font-bold text-indigo-700 transition hover:border-indigo-200 hover:bg-indigo-50">
                                                    Edit
                                                </a>
                                                <form action="delete.php" method="post" class="inline"
                                                      onsubmit="return confirm('Yakin ingin menghapus buku ini?');">
                                                    <input type="hidden" name="id" value="<?= (int) $book['id']; ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <button type="submit" class="inline-flex h-9 items-center rounded-lg border border-slate-200 px-3 text-xs font-bold text-red-600 transition hover:border-red-200 hover:bg-red-50">
                                                        Hapus
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="px-6 py-16 text-center">
                                        <p class="font-bold text-slate-700"><?= $search !== '' ? 'Buku tidak ditemukan' : 'Belum ada buku'; ?></p>
                                        <p class="mt-1 text-sm text-slate-400"><?= $search !== '' ? 'Coba kata kunci lain.' : 'Tambahkan buku pertama melalui tombol di atas.'; ?></p>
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
