<?php
require_once __DIR__ . '/../login/auth.php';
require_login();

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../koneksi.php';

$error = '';
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($requestMethod === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        die('Permintaan tidak valid. Muat ulang halaman dan coba lagi.');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
        $bookId = filter_var($_POST['book_id'] ?? null, FILTER_VALIDATE_INT);
        $borrowedInput = trim($_POST['borrowed_at'] ?? '');
        $returnedInput = trim($_POST['returned_at'] ?? '');
        $borrowedAt = DateTime::createFromFormat('Y-m-d\TH:i', $borrowedInput);
        $borrowedErrors = DateTime::getLastErrors();
        $returnedAt = $returnedInput === '' ? null : DateTime::createFromFormat('Y-m-d\TH:i', $returnedInput);
        $returnedErrors = $returnedInput === '' ? false : DateTime::getLastErrors();

        if (
            !$userId || $userId < 1 ||
            !$bookId || $bookId < 1 ||
            !$borrowedAt ||
            ($borrowedErrors && ($borrowedErrors['warning_count'] || $borrowedErrors['error_count'])) ||
            ($returnedInput !== '' && (
                !$returnedAt ||
                ($returnedErrors && ($returnedErrors['warning_count'] || $returnedErrors['error_count'])) ||
                $returnedAt < $borrowedAt
            ))
        ) {
            $error = 'Lengkapi peminjam, buku, dan tanggal yang valid. Tanggal kembali tidak boleh sebelum tanggal pinjam.';
        } else {
            $borrowedAtValue = $borrowedAt->format('Y-m-d H:i:s');
            $returnedAtValue = $returnedAt ? $returnedAt->format('Y-m-d H:i:s') : null;
            mysqli_begin_transaction($koneksi);
            $bookLock = mysqli_prepare($koneksi, 'SELECT total_copies FROM books WHERE id = ? FOR UPDATE');
            if (!$bookLock) {
                mysqli_rollback($koneksi);
                die('Gagal memeriksa stok buku: ' . mysqli_error($koneksi));
            }
            mysqli_stmt_bind_param($bookLock, 'i', $bookId);
            if (!mysqli_stmt_execute($bookLock)) {
                mysqli_rollback($koneksi);
                die('Gagal memeriksa stok buku: ' . mysqli_stmt_error($bookLock));
            }
            $bookStock = mysqli_fetch_assoc(mysqli_stmt_get_result($bookLock));
            mysqli_stmt_close($bookLock);

            if (!$bookStock) {
                mysqli_rollback($koneksi);
                $error = 'Buku yang dipilih tidak ditemukan. Muat ulang halaman dan coba lagi.';
            } else {
                $borrowedCountQuery = mysqli_prepare(
                    $koneksi,
                    'SELECT COUNT(*) AS borrowed_copies FROM loans WHERE book_id = ? AND returned_at IS NULL'
                );
                if (!$borrowedCountQuery) {
                    mysqli_rollback($koneksi);
                    die('Gagal memeriksa jumlah buku yang sedang dipinjam: ' . mysqli_error($koneksi));
                }
                mysqli_stmt_bind_param($borrowedCountQuery, 'i', $bookId);
                if (!mysqli_stmt_execute($borrowedCountQuery)) {
                    mysqli_rollback($koneksi);
                    die('Gagal memeriksa jumlah buku yang sedang dipinjam: ' . mysqli_stmt_error($borrowedCountQuery));
                }
                $borrowedCount = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($borrowedCountQuery))['borrowed_copies'];
                mysqli_stmt_close($borrowedCountQuery);

                if ($returnedAtValue === null && $borrowedCount >= (int) $bookStock['total_copies']) {
                    mysqli_rollback($koneksi);
                    $error = 'Semua eksemplar buku ini sedang dipinjam. Pilih buku lain atau tunggu hingga ada yang dikembalikan.';
                } else {
                    $insert = mysqli_prepare(
                        $koneksi,
                        'INSERT INTO loans (user_id, book_id, borrowed_at, returned_at) VALUES (?, ?, ?, ?)'
                    );
                    if (!$insert) {
                        mysqli_rollback($koneksi);
                        die('Gagal menyiapkan pencatatan peminjaman: ' . mysqli_error($koneksi));
                    }
                    mysqli_stmt_bind_param($insert, 'iiss', $userId, $bookId, $borrowedAtValue, $returnedAtValue);
                    if (!mysqli_stmt_execute($insert)) {
                        $insertError = mysqli_stmt_error($insert);
                        $insertErrorCode = mysqli_stmt_errno($insert);
                        mysqli_stmt_close($insert);
                        mysqli_rollback($koneksi);
                        if ($insertErrorCode === 1452) {
                            $error = 'Peminjam atau buku yang dipilih tidak ditemukan. Muat ulang halaman dan coba lagi.';
                        } else {
                            die('Gagal mencatat peminjaman: ' . $insertError);
                        }
                    } else {
                        mysqli_stmt_close($insert);
                        mysqli_commit($koneksi);
                        mysqli_close($koneksi);
                        header('Location: peminjaman.php');
                        exit;
                    }
                }
            }
        }
    } elseif ($action === 'return' || $action === 'delete') {
        $loanId = filter_var($_POST['loan_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$loanId || $loanId < 1) {
            http_response_code(400);
            die('ID peminjaman tidak valid.');
        }

        $sql = $action === 'return'
            ? 'UPDATE loans SET returned_at = NOW() WHERE id = ? AND returned_at IS NULL'
            : 'DELETE FROM loans WHERE id = ?';
        $statement = mysqli_prepare($koneksi, $sql);
        if (!$statement) {
            die('Gagal menyiapkan perubahan peminjaman: ' . mysqli_error($koneksi));
        }
        mysqli_stmt_bind_param($statement, 'i', $loanId);
        if (!mysqli_stmt_execute($statement)) {
            die('Gagal memperbarui peminjaman: ' . mysqli_stmt_error($statement));
        }
        mysqli_stmt_close($statement);
        mysqli_close($koneksi);
        header('Location: peminjaman.php');
        exit;
    } else {
        http_response_code(400);
        die('Aksi peminjaman tidak dikenal.');
    }
}

$users = [];
$userResult = mysqli_query($koneksi, "SELECT id, nama, username FROM tugas1 ORDER BY nama ASC, username ASC");
if (!$userResult) {
    die('Gagal mengambil data pengguna: ' . mysqli_error($koneksi));
}
while ($row = mysqli_fetch_assoc($userResult)) {
    $users[] = $row;
}
mysqli_free_result($userResult);

$books = [];
$bookResult = mysqli_query(
    $koneksi,
    'SELECT books.id, books.title, books.author, books.total_copies,
            GREATEST(books.total_copies - (
                SELECT COUNT(*) FROM loans WHERE loans.book_id = books.id AND loans.returned_at IS NULL
            ), 0) AS available_copies
     FROM books ORDER BY books.title ASC'
);
if (!$bookResult) {
    die('Gagal mengambil data buku: ' . mysqli_error($koneksi));
}
while ($row = mysqli_fetch_assoc($bookResult)) {
    $books[] = $row;
}
mysqli_free_result($bookResult);
$hasAvailableBooks = count(array_filter($books, static function ($book) {
    return (int) $book['available_copies'] > 0;
})) > 0;

$loanResult = mysqli_query(
    $koneksi,
    "SELECT loans.id, loans.borrowed_at, loans.returned_at,
            COALESCE(NULLIF(tugas1.nama, ''), NULLIF(tugas1.username, ''), CONCAT('Pengguna #', tugas1.id)) AS borrower,
            books.title AS book_title
     FROM loans
     INNER JOIN tugas1 ON tugas1.id = loans.user_id
     INNER JOIN books ON books.id = loans.book_id
     ORDER BY loans.borrowed_at DESC, loans.id DESC"
);
if (!$loanResult) {
    die('Gagal mengambil riwayat peminjaman: ' . mysqli_error($koneksi));
}

$loans = [];
while ($row = mysqli_fetch_assoc($loanResult)) {
    $loans[] = $row;
}
mysqli_free_result($loanResult);
$hasOptions = count($users) > 0 && $hasAvailableBooks;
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
    <title>Data Peminjaman</title>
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
                    <a href="../data_user.php" class="block rounded-lg px-4 py-3 text-sm font-semibold text-slate-600 hover:bg-slate-50">Dashboard</a>
                    <a href="../data_user.php" class="block rounded-lg px-4 py-3 text-sm font-semibold text-slate-600 hover:bg-slate-50">Data Pengguna</a>
                    <a href="../buku/buku.php" class="block rounded-lg px-4 py-3 text-sm font-semibold text-slate-600 hover:bg-slate-50">Data Buku</a>
                    <a href="peminjaman.php" class="block rounded-lg bg-indigo-50 px-4 py-3 text-sm font-semibold text-indigo-600">Data Peminjaman</a>
                </div>
            </nav>
        </aside>

        <div class="lg:col-start-2">
            <header class="flex h-[76px] items-center justify-between border-b border-slate-200 bg-white px-5 sm:px-8">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Datacoding</p>
                    <h1 class="mt-0.5 font-bold text-slate-900">Data Peminjaman</h1>
                </div>
                <div class="rounded-full bg-indigo-50 px-4 py-2 text-sm font-bold text-indigo-600">Admin</div>
            </header>

            <main class="px-5 py-7 sm:px-8 lg:px-10">
                <?php if (!$hasOptions): ?>
                    <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-900">
                        <?php if (!$users): ?>
                            Tambahkan setidaknya satu pengguna sebelum membuat peminjaman.
                        <?php elseif (!$hasAvailableBooks): ?>
                            Semua buku sedang dipinjam atau jumlah eksemplarnya nol.
                        <?php else: ?>
                            Tambahkan setidaknya satu pengguna dan satu buku sebelum membuat peminjaman.
                        <?php endif; ?>
                        <a href="../data_user.php" class="ml-1 font-bold underline">Kelola pengguna</a>
                        <span class="mx-1">·</span>
                        <a href="../buku/buku.php" class="font-bold underline">Kelola buku</a>
                    </div>
                <?php endif; ?>

                <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-7">
                    <div class="mb-5">
                        <h2 class="font-bold text-slate-900">Catat Peminjaman</h2>
                        <p class="mt-1 text-sm text-slate-500">Peminjaman gratis. Tanggal pengembalian boleh dikosongkan jika buku belum kembali.</p>
                    </div>

                    <?php if ($error !== ''): ?>
                        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" class="grid gap-5 md:grid-cols-2">
                        <input type="hidden" name="action" value="create">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <div>
                            <label for="user_id" class="mb-1.5 block text-sm font-semibold text-slate-700">Peminjam</label>
                            <select id="user_id" name="user_id" required <?= !$users ? 'disabled' : ''; ?>
                                    class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100 disabled:bg-slate-100">
                                <option value="">Pilih pengguna</option>
                                <?php foreach ($users as $user): ?>
                                    <?php $userLabel = trim($user['nama'] ?? '') ?: (trim($user['username'] ?? '') ?: 'Pengguna #' . $user['id']); ?>
                                    <option value="<?= (int) $user['id']; ?>" <?= (string) ($_POST['user_id'] ?? '') === (string) $user['id'] ? 'selected' : ''; ?>>
                                        <?= htmlspecialchars($userLabel, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="book_id" class="mb-1.5 block text-sm font-semibold text-slate-700">Buku</label>
                            <select id="book_id" name="book_id" required <?= !$hasAvailableBooks ? 'disabled' : ''; ?>
                                    class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100 disabled:bg-slate-100">
                                <option value="">Pilih buku</option>
                                <?php foreach ($books as $book): ?>
                                    <option value="<?= (int) $book['id']; ?>" <?= (int) $book['available_copies'] < 1 ? 'disabled' : ''; ?> <?= (string) ($_POST['book_id'] ?? '') === (string) $book['id'] ? 'selected' : ''; ?>>
                                        <?= htmlspecialchars($book['title'] . ' — ' . $book['author'] . ' (' . (int) $book['available_copies'] . '/' . (int) $book['total_copies'] . ' tersedia)', ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="borrowed_at" class="mb-1.5 block text-sm font-semibold text-slate-700">Tanggal dipinjam</label>
                            <input id="borrowed_at" type="datetime-local" name="borrowed_at" required
                                   value="<?= htmlspecialchars($_POST['borrowed_at'] ?? date('Y-m-d\TH:i'), ENT_QUOTES, 'UTF-8'); ?>"
                                   class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                        </div>
                        <div>
                            <label for="returned_at" class="mb-1.5 block text-sm font-semibold text-slate-700">Tanggal dikembalikan</label>
                            <input id="returned_at" type="datetime-local" name="returned_at"
                                   value="<?= htmlspecialchars($_POST['returned_at'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                   class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                        </div>
                        <div class="flex justify-end md:col-span-2">
                            <button type="submit" <?= !$hasOptions ? 'disabled' : ''; ?>
                                    class="rounded-xl bg-indigo-600 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-indigo-100 transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50">
                                Catat Peminjaman
                            </button>
                        </div>
                    </form>
                </section>

                <section class="mt-6 overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-5 py-5 sm:px-6">
                        <h2 class="font-bold text-slate-900">Riwayat peminjaman</h2>
                        <p class="mt-1 text-sm text-slate-500"><?= count($loans); ?> transaksi tercatat</p>
                    </div>
                    <div class="soft-scrollbar overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="border-b border-slate-100 bg-slate-50/80 text-xs font-bold uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th class="px-5 py-4">Peminjam</th>
                                    <th class="px-5 py-4">Buku</th>
                                    <th class="px-5 py-4">Dipinjam</th>
                                    <th class="px-5 py-4">Dikembalikan</th>
                                    <th class="px-5 py-4">Status</th>
                                    <th class="px-5 py-4 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if ($loans): ?>
                                    <?php foreach ($loans as $loan): ?>
                                        <tr class="transition hover:bg-indigo-50/40">
                                            <td class="whitespace-nowrap px-5 py-4 font-semibold text-slate-800"><?= htmlspecialchars($loan['borrower'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="px-5 py-4 text-slate-700"><?= htmlspecialchars($loan['book_title'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="whitespace-nowrap px-5 py-4 text-slate-600"><?= htmlspecialchars(date('d M Y H:i', strtotime($loan['borrowed_at'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="whitespace-nowrap px-5 py-4 text-slate-600">
                                                <?= $loan['returned_at'] ? htmlspecialchars(date('d M Y H:i', strtotime($loan['returned_at'])), ENT_QUOTES, 'UTF-8') : '—'; ?>
                                            </td>
                                            <td class="whitespace-nowrap px-5 py-4">
                                                <?php if ($loan['returned_at']): ?>
                                                    <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700">Dikembalikan</span>
                                                <?php else: ?>
                                                    <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-bold text-amber-700">Dipinjam</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="whitespace-nowrap px-5 py-4">
                                                <div class="flex justify-end gap-2">
                                                    <?php if (!$loan['returned_at']): ?>
                                                        <form method="post" class="inline">
                                                            <input type="hidden" name="action" value="return">
                                                            <input type="hidden" name="loan_id" value="<?= (int) $loan['id']; ?>">
                                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                            <button type="submit" class="rounded-lg border border-emerald-200 px-3 py-1.5 text-xs font-bold text-emerald-700 hover:bg-emerald-50">Tandai kembali</button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <form method="post" class="inline" onsubmit="return confirm('Yakin ingin menghapus catatan peminjaman ini?');">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="loan_id" value="<?= (int) $loan['id']; ?>">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <button type="submit" class="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-bold text-red-600 hover:bg-red-50">Hapus</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="px-5 py-14 text-center text-slate-500">Belum ada catatan peminjaman.</td>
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
