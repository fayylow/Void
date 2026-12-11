<?php
require_once __DIR__ . '/../login/auth.php';
require_login();

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../koneksi.php';

$action = $_GET['action'] ?? 'list';
$search = trim($_GET['search'] ?? '');
$error = '';
$success = $_GET['status'] ?? '';
$title = '';
$author = '';
$totalCopies = '1';
$editBook = null;
$editId = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        die('Permintaan tidak valid.');
    }

    $postAction = $_POST['action'] ?? '';

    if ($postAction === 'create') {
        $title = trim($_POST['title'] ?? '');
        $author = trim($_POST['author'] ?? '');
        $totalCopies = trim($_POST['total_copies'] ?? '');
        $totalCopiesValue = filter_var($_POST['total_copies'] ?? null, FILTER_VALIDATE_INT);

        if ($title === '' || strlen($title) > 255 || $author === '' || strlen($author) > 255 ||
            $totalCopiesValue === false || $totalCopiesValue < 0 || $totalCopiesValue > 2147483647) {
            $error = 'Judul dan penulis wajib diisi maksimal 255 karakter, serta jumlah buku harus berupa angka 0 atau lebih.';
            $action = 'create';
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
            header('Location: index.php?status=created');
            exit;
        }
    }

    if ($postAction === 'update') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $editId = $id;
        $title = trim($_POST['title'] ?? '');
        $author = trim($_POST['author'] ?? '');
        $totalCopies = trim($_POST['total_copies'] ?? '');
        $totalCopiesValue = filter_var($_POST['total_copies'] ?? null, FILTER_VALIDATE_INT);

        if (!$id || $id < 1) {
            http_response_code(400);
            die('ID buku tidak valid.');
        }

        if ($title === '' || strlen($title) > 255 || $author === '' || strlen($author) > 255 ||
            $totalCopiesValue === false || $totalCopiesValue < 0 || $totalCopiesValue > 2147483647) {
            $error = 'Judul dan penulis wajib diisi maksimal 255 karakter, serta jumlah buku harus berupa angka 0 atau lebih.';
            $action = 'edit';
        } else {
            mysqli_begin_transaction($koneksi);

            $lock = mysqli_prepare($koneksi, 'SELECT id FROM books WHERE id = ? FOR UPDATE');
            mysqli_stmt_bind_param($lock, 'i', $id);
            mysqli_stmt_execute($lock);
            $currentBook = mysqli_fetch_assoc(mysqli_stmt_get_result($lock));
            mysqli_stmt_close($lock);

            if (!$currentBook) {
                mysqli_rollback($koneksi);
                http_response_code(404);
                die('Data buku tidak ditemukan.');
            }

            $borrowedQuery = mysqli_prepare(
                $koneksi,
                'SELECT COUNT(*) AS borrowed_copies FROM loans WHERE book_id = ? AND returned_at IS NULL'
            );
            mysqli_stmt_bind_param($borrowedQuery, 'i', $id);
            mysqli_stmt_execute($borrowedQuery);
            $borrowedCopies = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($borrowedQuery))['borrowed_copies'];
            mysqli_stmt_close($borrowedQuery);

            if ($totalCopiesValue < $borrowedCopies) {
                mysqli_rollback($koneksi);
                $error = 'Jumlah buku tidak boleh kurang dari jumlah eksemplar yang sedang dipinjam.';
                $action = 'edit';
                $totalCopies = (string) $totalCopiesValue;
            } else {
                $update = mysqli_prepare(
                    $koneksi,
                    'UPDATE books SET title = ?, author = ?, total_copies = ? WHERE id = ?'
                );
                if (!$update) {
                    mysqli_rollback($koneksi);
                    die('Gagal menyiapkan perubahan: ' . mysqli_error($koneksi));
                }
                mysqli_stmt_bind_param($update, 'ssii', $title, $author, $totalCopiesValue, $id);
                if (!mysqli_stmt_execute($update)) {
                    mysqli_rollback($koneksi);
                    die('Gagal memperbarui buku: ' . mysqli_stmt_error($update));
                }
                mysqli_stmt_close($update);
                mysqli_commit($koneksi);
                header('Location: index.php?status=updated');
                exit;
            }
        }
    }

    if ($postAction === 'delete') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) {
            http_response_code(400);
            die('ID buku tidak valid.');
        }

        $delete = mysqli_prepare($koneksi, 'DELETE FROM books WHERE id = ?');
        if (!$delete) {
            die('Gagal menyiapkan penghapusan: ' . mysqli_error($koneksi));
        }
        mysqli_stmt_bind_param($delete, 'i', $id);
        if (!mysqli_stmt_execute($delete)) {
            die('Gagal menghapus buku. Buku mungkin masih memiliki data peminjaman: ' . mysqli_stmt_error($delete));
        }
        mysqli_stmt_close($delete);
        header('Location: index.php?status=deleted');
        exit;
    }
}

if ($action === 'edit') {
    $id = $editId ?: filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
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
    $editBook = mysqli_fetch_assoc(mysqli_stmt_get_result($select));
    mysqli_stmt_close($select);

    if (!$editBook) {
        http_response_code(404);
        die('Data buku tidak ditemukan.');
    }

    if ($error === '' || $title === '') {
        $title = $editBook['title'];
        $author = $editBook['author'];
        $totalCopies = (string) $editBook['total_copies'];
    }
}

$books = [];
if ($action === 'list') {
    if ($search !== '') {
        $pattern = '%' . $search . '%';
        $query = mysqli_prepare(
            $koneksi,
            'SELECT books.id, books.title, books.author, books.total_copies,
                    GREATEST(books.total_copies - (
                        SELECT COUNT(*) FROM loans WHERE loans.book_id = books.id AND loans.returned_at IS NULL
                    ), 0) AS available_copies
             FROM books
             WHERE books.title LIKE ? OR books.author LIKE ?
             ORDER BY books.id DESC'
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
        die('Gagal mengambil data buku: ' . mysqli_error($koneksi));
    }
    while ($row = mysqli_fetch_assoc($result)) {
        $books[] = $row;
    }
    if (isset($query) && $query instanceof mysqli_stmt) {
        mysqli_stmt_close($query);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://cdn.tailwindcss.com"></script>
    <title>CRUD Buku</title>
</head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900 sm:p-8">
    <main class="mx-auto max-w-6xl">
        <?php if ($success): ?>
            <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">
                <?php
                if ($success === 'created') echo 'Buku berhasil ditambahkan.';
                if ($success === 'updated') echo 'Buku berhasil diperbarui.';
                if ($success === 'deleted') echo 'Buku berhasil dihapus.';
                ?>
            </div>
        <?php endif; ?>

        <?php if ($action === 'create' || $action === 'edit'): ?>
            <?php
            $isEdit = $action === 'edit';
            if ($isEdit && $title === '' && $editBook) {
                $title = $editBook['title'];
                $author = $editBook['author'];
                $totalCopies = (string) $editBook['total_copies'];
            }
            ?>
            <section class="mx-auto max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-xl">
                <h1 class="text-2xl font-bold"><?= $isEdit ? 'Edit Buku' : 'Tambah Buku'; ?></h1>

                <?php if ($error): ?>
                    <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <form method="post" class="mt-6 space-y-5">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create'; ?>">
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="id" value="<?= (int) $editBook['id']; ?>">
                    <?php endif; ?>

                    <div>
                        <label for="title" class="mb-1.5 block text-sm font-semibold">Judul</label>
                        <input id="title" name="title" maxlength="255" required
                               value="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?>"
                               class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 outline-none focus:border-indigo-500">
                    </div>
                    <div>
                        <label for="author" class="mb-1.5 block text-sm font-semibold">Penulis</label>
                        <input id="author" name="author" maxlength="255" required
                               value="<?= htmlspecialchars($author, ENT_QUOTES, 'UTF-8'); ?>"
                               class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 outline-none focus:border-indigo-500">
                    </div>
                    <div>
                        <label for="total_copies" class="mb-1.5 block text-sm font-semibold">Jumlah Buku</label>
                        <input id="total_copies" name="total_copies" type="number"
                               min="<?= $isEdit ? (int) $editBook['borrowed_copies'] : 0; ?>"
                               max="2147483647" step="1" required
                               value="<?= htmlspecialchars($totalCopies, ENT_QUOTES, 'UTF-8'); ?>"
                               class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 outline-none focus:border-indigo-500">
                        <?php if ($isEdit): ?>
                            <p class="mt-1 text-xs text-slate-500">Minimal <?= (int) $editBook['borrowed_copies']; ?> karena sedang dipinjam.</p>
                        <?php endif; ?>
                    </div>
                    <div class="flex justify-end gap-3">
                        <a href="index.php" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold">Batal</a>
                        <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white">
                            <?= $isEdit ? 'Simpan Perubahan' : 'Simpan'; ?>
                        </button>
                    </div>
                </form>
            </section>
        <?php else: ?>
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-lg">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-5">
                    <div>
                        <h1 class="text-2xl font-bold">CRUD Data Buku</h1>
                        <p class="mt-1 text-sm text-slate-500">Tambah, lihat, ubah, dan hapus data buku.</p>
                    </div>
                    <a href="index.php?action=create" class="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white">+ Tambah Buku</a>
                </div>

                <div class="border-b border-slate-100 p-5">
                    <form method="get" class="max-w-md">
                        <input type="text" name="search" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="Cari judul atau penulis..."
                               class="w-full rounded-lg border border-slate-300 px-4 py-2.5 outline-none focus:border-indigo-500">
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500">
                            <tr>
                                <th class="px-6 py-4">No</th>
                                <th class="px-5 py-4">Judul</th>
                                <th class="px-5 py-4">Penulis</th>
                                <th class="px-5 py-4">Tersedia / Total</th>
                                <th class="px-6 py-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if ($books): ?>
                                <?php foreach ($books as $index => $book): ?>
                                    <tr>
                                        <td class="px-6 py-4 text-slate-500"><?= $index + 1; ?></td>
                                        <td class="px-5 py-4 font-bold"><?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="px-5 py-4"><?= htmlspecialchars($book['author'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="px-5 py-4"><?= (int) $book['available_copies']; ?> / <?= (int) $book['total_copies']; ?></td>
                                        <td class="px-6 py-4">
                                            <div class="flex justify-end gap-2">
                                                <a href="index.php?action=edit&id=<?= (int) $book['id']; ?>"
                                                   class="rounded-lg border border-indigo-200 px-3 py-2 text-xs font-bold text-indigo-700">Edit</a>
                                                <form action="index.php" method="post"
                                                      onsubmit="return confirm('Yakin ingin menghapus buku ini?');">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int) $book['id']; ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <button type="submit" class="rounded-lg border border-red-200 px-3 py-2 text-xs font-bold text-red-600">Hapus</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="px-6 py-12 text-center text-slate-500">
                                        <?= $search !== '' ? 'Buku tidak ditemukan.' : 'Belum ada data buku.'; ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>
<?php mysqli_close($koneksi); ?>
