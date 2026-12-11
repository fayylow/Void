<?php
require_once __DIR__ . '/../login/auth.php';
require_login();
require_once __DIR__ . '/../koneksi.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    die('Metode permintaan tidak diizinkan.');
}

if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    die('Permintaan tidak valid.');
}

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
$title = trim($_POST['title'] ?? '');
$author = trim($_POST['author'] ?? '');
$totalCopies = filter_var($_POST['total_copies'] ?? null, FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    die('ID buku tidak valid.');
}

if ($title === '' || strlen($title) > 255 || $author === '' || strlen($author) > 255 ||
    $totalCopies === false || $totalCopies < 0 || $totalCopies > 2147483647) {
    http_response_code(422);
    die('Judul dan penulis wajib diisi maksimal 255 karakter, serta jumlah buku harus berupa angka 0 atau lebih.');
}

mysqli_begin_transaction($koneksi);
$lock = mysqli_prepare($koneksi, 'SELECT total_copies FROM books WHERE id = ? FOR UPDATE');
if (!$lock) {
    mysqli_rollback($koneksi);
    die('Gagal memeriksa stok buku: ' . mysqli_error($koneksi));
}
mysqli_stmt_bind_param($lock, 'i', $id);
if (!mysqli_stmt_execute($lock)) {
    mysqli_rollback($koneksi);
    die('Gagal memeriksa stok buku: ' . mysqli_stmt_error($lock));
}
$currentBook = mysqli_fetch_assoc(mysqli_stmt_get_result($lock));
mysqli_stmt_close($lock);
if (!$currentBook) {
    mysqli_rollback($koneksi);
    http_response_code(404);
    die('Data buku tidak ditemukan.');
}

$borrowedQuery = mysqli_prepare($koneksi, 'SELECT COUNT(*) AS borrowed_copies FROM loans WHERE book_id = ? AND returned_at IS NULL');
if (!$borrowedQuery) {
    mysqli_rollback($koneksi);
    die('Gagal memeriksa peminjaman aktif: ' . mysqli_error($koneksi));
}
mysqli_stmt_bind_param($borrowedQuery, 'i', $id);
if (!mysqli_stmt_execute($borrowedQuery)) {
    mysqli_rollback($koneksi);
    die('Gagal memeriksa peminjaman aktif: ' . mysqli_stmt_error($borrowedQuery));
}
$borrowedCopies = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($borrowedQuery))['borrowed_copies'];
mysqli_stmt_close($borrowedQuery);
if ($totalCopies < $borrowedCopies) {
    mysqli_rollback($koneksi);
    http_response_code(422);
    die('Jumlah buku tidak boleh kurang dari jumlah eksemplar yang sedang dipinjam.');
}

$update = mysqli_prepare($koneksi, 'UPDATE books SET title = ?, author = ?, total_copies = ? WHERE id = ?');
if (!$update) {
    mysqli_rollback($koneksi);
    die('Gagal menyiapkan perubahan: ' . mysqli_error($koneksi));
}

mysqli_stmt_bind_param($update, 'ssii', $title, $author, $totalCopies, $id);
if (!mysqli_stmt_execute($update)) {
    mysqli_rollback($koneksi);
    die('Gagal memperbarui buku: ' . mysqli_stmt_error($update));
}

mysqli_stmt_close($update);
mysqli_commit($koneksi);
mysqli_close($koneksi);
header('Location: buku.php');
exit;
