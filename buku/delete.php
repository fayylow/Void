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
    die('Gagal menghapus buku: ' . mysqli_stmt_error($delete));
}

mysqli_stmt_close($delete);
mysqli_close($koneksi);
header('Location: buku.php');
exit;
