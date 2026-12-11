<?php
require_once __DIR__ . '/../login/auth.php';
require_login();

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../koneksi.php';

$title = '';
$author = '';
$totalCopies = '1';
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        die('Permintaan tidak valid. Muat ulang halaman dan coba lagi.');
    }

    $title = trim($_POST['title'] ?? '');
    $author = trim($_POST['author'] ?? '');
    $totalCopies = trim($_POST['total_copies'] ?? '');
    $totalCopiesValue = filter_var($totalCopies, FILTER_VALIDATE_INT);

    if ($title === '' || strlen($title) > 255 || $author === '' || strlen($author) > 255 ||
        $totalCopiesValue === false || $totalCopiesValue < 0 || $totalCopiesValue > 2147483647) {
        $error = 'Judul dan penulis wajib diisi maksimal 255 karakter, serta jumlah buku harus berupa angka 0 atau lebih.';
    } else {
        $insert = mysqli_prepare($koneksi, 'INSERT INTO books (title, author, total_copies) VALUES (?, ?, ?)');
        if (!$insert) {
            die('Gagal menyiapkan penyimpanan: ' . mysqli_error($koneksi));
        }
        mysqli_stmt_bind_param($insert, 'ssi', $title, $author, $totalCopiesValue);
        if (!mysqli_stmt_execute($insert)) {
            die('Gagal menyimpan buku: ' . mysqli_stmt_error($insert));
        }
        mysqli_stmt_close($insert);
        mysqli_close($koneksi);
        header('Location: buku.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://cdn.tailwindcss.com"></script>
    <title>Tambah Buku</title>
</head>
<body class="grid min-h-screen place-items-center bg-slate-100 p-4 text-slate-900">
    <main class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-xl sm:p-8">
        <h1 class="text-2xl font-bold">Tambah Buku</h1>
        <p class="mt-1 text-sm text-slate-500">Masukkan judul, penulis, dan jumlah eksemplar buku.</p>

        <?php if ($error): ?>
            <div class="mt-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <form method="post" class="mt-6 space-y-5">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <div>
                <label for="title" class="mb-1.5 block text-sm font-semibold">Judul</label>
                <input id="title" name="title" maxlength="255" required value="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?>"
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
            </div>
            <div>
                <label for="author" class="mb-1.5 block text-sm font-semibold">Penulis</label>
                <input id="author" name="author" maxlength="255" required value="<?= htmlspecialchars($author, ENT_QUOTES, 'UTF-8'); ?>"
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
            </div>
            <div>
                <label for="total_copies" class="mb-1.5 block text-sm font-semibold">Jumlah buku</label>
                <input id="total_copies" name="total_copies" type="number" min="0" max="2147483647" step="1" required value="<?= htmlspecialchars($totalCopies, ENT_QUOTES, 'UTF-8'); ?>"
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
            </div>
            <div class="flex justify-end gap-3 border-t border-slate-100 pt-5">
                <a href="buku.php" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</a>
                <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Simpan</button>
            </div>
        </form>
    </main>
</body>
</html>
