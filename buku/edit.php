<?php
require_once __DIR__ . '/../login/auth.php';
require_login();

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../koneksi.php';

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(400);
    die('ID buku tidak valid.');
}

$select = mysqli_prepare(
    $koneksi,
    'SELECT books.id, books.title, books.author, books.total_copies,
            (SELECT COUNT(*) FROM loans WHERE loans.book_id = books.id AND loans.returned_at IS NULL) AS borrowed_copies
     FROM books WHERE books.id = ?'
);
mysqli_stmt_bind_param($select, 'i', $id);
mysqli_stmt_execute($select);
$result = mysqli_stmt_get_result($select);
$book = mysqli_fetch_assoc($result);
mysqli_stmt_close($select);

if (!$book) {
    http_response_code(404);
    die('Data buku tidak ditemukan.');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://cdn.tailwindcss.com"></script>
    <title>Edit Buku</title>
</head>
<body class="grid min-h-screen place-items-center bg-slate-100 p-4 text-slate-900">
    <main class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-xl sm:p-8">
        <h1 class="text-2xl font-bold">Edit Buku</h1>
        <p class="mt-1 text-sm text-slate-500">Perbarui judul, penulis, dan jumlah eksemplar buku.</p>

        <form action="update.php" method="post" class="mt-6 space-y-5">
            <input type="hidden" name="id" value="<?= (int) $book['id']; ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <div>
                <label for="title" class="mb-1.5 block text-sm font-semibold">Judul</label>
                <input id="title" name="title" maxlength="255" required
                       value="<?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8'); ?>"
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
            </div>
            <div>
                <label for="author" class="mb-1.5 block text-sm font-semibold">Penulis</label>
                <input id="author" name="author" maxlength="255" required
                       value="<?= htmlspecialchars($book['author'], ENT_QUOTES, 'UTF-8'); ?>"
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
            </div>
            <div>
                <label for="total_copies" class="mb-1.5 block text-sm font-semibold">Jumlah buku</label>
                <input id="total_copies" name="total_copies" type="number" min="<?= (int) $book['borrowed_copies']; ?>" max="2147483647" step="1" required
                       value="<?= (int) $book['total_copies']; ?>"
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                <p class="mt-1 text-xs text-slate-500">Minimal <?= (int) $book['borrowed_copies']; ?> karena sejumlah itu sedang dipinjam.</p>
            </div>
            <div class="flex justify-end gap-3 border-t border-slate-100 pt-5">
                <a href="buku.php" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</a>
                <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Simpan Perubahan</button>
            </div>
        </form>
    </main>
</body>
</html>
