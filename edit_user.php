<?php
require_once __DIR__ . '/login/auth.php';
require_login();
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/koneksi.php';

$id = filter_var(
    $requestMethod === 'POST' ? ($_POST['id'] ?? null) : ($_GET['id'] ?? null),
    FILTER_VALIDATE_INT
);
if (!$id || $id < 1) {
    http_response_code(400);
    die('ID pengguna tidak valid.');
}

$select = mysqli_prepare($koneksi, 'SELECT nama, username, kode, email, `update` FROM tugas1 WHERE id = ?');
if (!$select) {
    die('Gagal menyiapkan pembacaan data: ' . mysqli_error($koneksi));
}

mysqli_stmt_bind_param($select, 'i', $id);
if (!mysqli_stmt_execute($select)) {
    die('Gagal membaca data: ' . mysqli_stmt_error($select));
}

$result = mysqli_stmt_get_result($select);
$user = mysqli_fetch_assoc($result);
mysqli_stmt_close($select);
if (!$user) {
    http_response_code(404);
    die('Data pengguna tidak ditemukan.');
}

$nama = $user['nama'];
$username = $user['username'];
$kode = $user['kode'];
$email = $user['email'];
$waktuTerdaftar = $user['update']
    ? date('Y-m-d\TH:i', strtotime($user['update']))
    : '';
$error = '';

if ($requestMethod === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        die('Permintaan tidak valid. Muat ulang halaman dan coba lagi.');
    }

    $nama = trim($_POST['nama'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $kode = trim($_POST['kode'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $waktuTerdaftar = trim($_POST['update'] ?? '');
    $tanggal = DateTime::createFromFormat('Y-m-d\TH:i', $waktuTerdaftar);
    $tanggalErrors = DateTime::getLastErrors();

    if (
        $nama === '' ||
        strlen($nama) > 50 ||
        $username === '' ||
        strlen($username) > 50 ||
        $kode === '' ||
        strlen($kode) > 50 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 50 ||
        !$tanggal ||
        ($tanggalErrors && ($tanggalErrors['warning_count'] || $tanggalErrors['error_count']))
    ) {
        $error = 'Periksa kembali nama, username, kode, email, dan waktu pendaftaran.';
    } else {
        $waktuTerdaftar = $tanggal->format('Y-m-d H:i:s');
        if ($password !== '') {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $update = mysqli_prepare(
                $koneksi,
                'UPDATE tugas1 SET nama = ?, username = ?, kode = ?, email = ?, `password` = ?, `update` = ? WHERE id = ?'
            );
            if (!$update) {
                die('Gagal menyiapkan perubahan data: ' . mysqli_error($koneksi));
            }
            mysqli_stmt_bind_param(
                $update,
                'ssssssi',
                $nama,
                $username,
                $kode,
                $email,
                $passwordHash,
                $waktuTerdaftar,
                $id
            );
        } else {
            $update = mysqli_prepare(
                $koneksi,
                'UPDATE tugas1 SET nama = ?, username = ?, kode = ?, email = ?, `update` = ? WHERE id = ?'
            );
            if (!$update) {
                die('Gagal menyiapkan perubahan data: ' . mysqli_error($koneksi));
            }
            mysqli_stmt_bind_param($update, 'sssssi', $nama, $username, $kode, $email, $waktuTerdaftar, $id);
        }

        if (!mysqli_stmt_execute($update)) {
            die('Gagal menyimpan perubahan: ' . mysqli_stmt_error($update));
        }

        mysqli_stmt_close($update);
        mysqli_close($koneksi);
        ?>
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <script src="https://cdn.tailwindcss.com"></script>
            <title>Data Diperbarui</title>
        </head>
        <body class="grid min-h-screen place-items-center bg-slate-100 p-6 text-slate-900">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-xl">
                <div class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-emerald-100 text-2xl font-bold text-emerald-700" aria-hidden="true">✓</div>
                <h1 class="mt-4 text-xl font-bold">Data berhasil diperbarui</h1>
                <p class="mt-2 text-sm text-slate-500">Daftar pengguna sedang diperbarui.</p>
                <a href="data_user.php" class="mt-6 inline-flex rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Kembali ke daftar</a>
            </div>
            <script>
                if (window.opener && !window.opener.closed) {
                    window.opener.location.reload();
                    window.close();
                } else {
                    window.location.href = 'data_user.php';
                }
            </script>
        </body>
        </html>
        <?php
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
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <title>Edit Pengguna</title>
    <style>
        body { font-family: 'DM Sans', sans-serif; }
    </style>
</head>
<body class="min-h-screen bg-[radial-gradient(circle_at_top_left,_#eef2ff,_#f8fafc_55%,_#eef2ff)] p-4 text-slate-900 sm:p-6">
    <main class="mx-auto max-w-2xl overflow-hidden rounded-3xl border border-white/80 bg-white shadow-[0_24px_70px_rgba(79,70,229,.16)]">
        <div class="relative overflow-hidden bg-gradient-to-br from-indigo-700 via-indigo-600 to-violet-600 px-6 py-7 text-white sm:px-8">
            <div class="absolute -right-16 -top-20 h-48 w-48 rounded-full border border-white/10"></div>
            <div class="relative flex items-start justify-between">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-indigo-100">Manajemen pengguna</p>
                    <h1 class="mt-2 text-2xl font-bold">Edit Pengguna</h1>
                    <p class="mt-2 text-sm text-indigo-100">Perbarui informasi pengguna.</p>
                </div>
                <button type="button" onclick="window.close()" aria-label="Tutup popup" class="grid h-9 w-9 place-items-center rounded-full text-xl leading-none text-white/80 transition hover:bg-white/15 hover:text-white">&times;</button>
            </div>
        </div>

        <form method="post" class="grid gap-5 p-6 sm:grid-cols-2 sm:p-8">
            <input type="hidden" name="id" value="<?= (int) $id; ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($error !== ''): ?>
                <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 sm:col-span-2">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>
            <div>
                <label for="nama" class="mb-1.5 block text-sm font-medium text-slate-700">Nama</label>
                <input type="text" id="nama" name="nama" maxlength="50" value="<?= htmlspecialchars($nama, ENT_QUOTES, 'UTF-8'); ?>" required
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
            </div>
            <div>
                <label for="username" class="mb-1.5 block text-sm font-medium text-slate-700">Username</label>
                <input type="text" id="username" name="username" maxlength="50" value="<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?>" required
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
            </div>
            <div>
                <label for="kode" class="mb-1.5 block text-sm font-medium text-slate-700">Kode</label>
                <input type="text" id="kode" name="kode" maxlength="50" value="<?= htmlspecialchars($kode, ENT_QUOTES, 'UTF-8'); ?>" required
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
            </div>
            <div>
                <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">Email</label>
                <input type="email" id="email" name="email" maxlength="50" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>" required
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
            </div>
            <div>
                <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">Password baru</label>
                <input type="password" id="password" name="password"
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                <p class="mt-1.5 text-xs text-slate-500">Kosongkan jika tidak ingin mengganti password.</p>
            </div>
            <div>
                <label for="update" class="mb-1.5 block text-sm font-medium text-slate-700">Terdaftar Pada</label>
                <input type="datetime-local" id="update" name="update" value="<?= htmlspecialchars($waktuTerdaftar, ENT_QUOTES, 'UTF-8'); ?>" required
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
            </div>
            <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-5 sm:col-span-2 sm:flex-row sm:justify-end">
                <a href="data_user.php" class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</a>
                <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-200">Simpan Perubahan</button>
            </div>
        </form>
    </main>
</body>
</html>