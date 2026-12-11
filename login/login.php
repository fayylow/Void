<?php
require_once __DIR__ . '/auth.php';

if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    header('Location: /Latiansql/buku/index.php');
    exit;
}

require_once __DIR__ . '/../koneksi.php';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        die('Permintaan login tidak valid.');
    }

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Masukkan email dan password yang valid.';
    } else {
        $query = mysqli_prepare(
            $koneksi,
            'SELECT id, nama, username, email, `password` FROM tugas1 WHERE email = ? LIMIT 1'
        );
        if (!$query) {
            die('Gagal menyiapkan login: ' . mysqli_error($koneksi));
        }

        mysqli_stmt_bind_param($query, 's', $email);
        if (!mysqli_stmt_execute($query)) {
            die('Gagal melakukan login: ' . mysqli_stmt_error($query));
        }

        $result = mysqli_stmt_get_result($query);
        $user = mysqli_fetch_assoc($result);
        mysqli_stmt_close($query);

        $storedPassword = (string) ($user['password'] ?? '');
        $passwordInfo = password_get_info($storedPassword);
        $isLegacyPassword = $storedPassword !== '' && $passwordInfo['algoName'] === 'unknown';
        $passwordIsValid = $user && (
            (!$isLegacyPassword && password_verify($password, $storedPassword)) ||
            ($isLegacyPassword && hash_equals($storedPassword, $password))
        );

        if ($passwordIsValid) {
            if ($isLegacyPassword) {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $upgrade = mysqli_prepare($koneksi, 'UPDATE tugas1 SET `password` = ? WHERE id = ?');
                if (!$upgrade) {
                    die('Gagal menyiapkan pembaruan keamanan password: ' . mysqli_error($koneksi));
                }
                mysqli_stmt_bind_param($upgrade, 'si', $passwordHash, $user['id']);
                if (!mysqli_stmt_execute($upgrade)) {
                    die('Gagal memperbarui keamanan password: ' . mysqli_stmt_error($upgrade));
                }
                mysqli_stmt_close($upgrade);
            }

            session_regenerate_id(true);
            $_SESSION['logged_in'] = true;
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['nama'] = $user['nama'] ?: $user['username'];

            header('Location: /Latiansql/buku/index.php');
            exit;
        }

        $error = 'Email atau password salah.';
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
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <title>Login | Datacoding</title>
    <style>
        body { font-family: 'DM Sans', sans-serif; }
        .display-font { font-family: 'Playfair Display', serif; }
        .book { box-shadow: inset 7px 0 8px rgb(15 23 42 / 20%), 5px 8px 14px rgb(15 23 42 / 25%); }
        .shelf { box-shadow: 0 12px 20px rgb(15 23 42 / 35%), inset 0 5px 8px rgb(255 255 255 / 12%); }
        .book-title { writing-mode: vertical-rl; transform: rotate(180deg); }
    </style>
</head>
<body class="min-h-screen overflow-x-hidden bg-[#101827] text-slate-900">
    <main class="relative isolate grid min-h-screen lg:grid-cols-[1.05fr_.95fr]">
        <div class="pointer-events-none absolute inset-0 -z-10 overflow-hidden" aria-hidden="true">
            <div class="absolute -left-32 -top-32 h-96 w-96 rounded-full bg-indigo-500/20 blur-3xl"></div>
            <div class="absolute -bottom-40 right-0 h-[30rem] w-[30rem] rounded-full bg-amber-400/10 blur-3xl"></div>
        </div>

        <section class="relative hidden min-h-screen flex-col justify-between overflow-hidden px-12 py-10 text-white lg:flex xl:px-20">
            <a href="/Latiansql/" class="flex items-center gap-3">
                <span class="grid h-11 w-11 place-items-center rounded-2xl bg-amber-300 text-xl font-bold text-slate-900">D</span>
                <span class="text-lg font-bold tracking-wide">Datacoding</span>
            </a>

            <div class="relative z-10 max-w-xl pb-20">
                <p class="mb-5 text-xs font-bold uppercase tracking-[.28em] text-amber-300">Perpustakaan digital</p>
                <h1 class="display-font text-5xl leading-tight xl:text-6xl">Setiap buku punya dunia untuk dijelajahi.</h1>
                <p class="mt-5 max-w-md text-base leading-7 text-slate-300">Masuk dan lanjutkan perjalananmu mengelola koleksi, peminjaman, dan cerita-cerita hebat.</p>
            </div>

            <div class="absolute bottom-10 right-10 w-[min(42vw,520px)]" aria-hidden="true">
                <div class="flex h-52 items-end justify-center gap-2 px-7">
                    <div class="book mb-1 flex h-36 w-12 items-center justify-center rounded-l-md border-l-4 border-rose-200/50 bg-gradient-to-b from-rose-400 to-rose-700">
                        <span class="book-title text-[10px] font-bold tracking-widest text-rose-50">SENJA DI KOTA</span>
                    </div>
                    <div class="book flex h-44 w-14 items-center justify-center rounded-l-md border-l-4 border-amber-100/50 bg-gradient-to-b from-amber-300 to-orange-600">
                        <span class="book-title text-[10px] font-bold tracking-widest text-amber-50">ATLAS DUNIA</span>
                    </div>
                    <div class="book mb-2 flex h-32 w-11 items-center justify-center rounded-l-md border-l-4 border-teal-100/50 bg-gradient-to-b from-teal-300 to-teal-700">
                        <span class="book-title text-[9px] font-bold tracking-widest text-teal-50">LAUT BERCERITA</span>
                    </div>
                    <div class="book flex h-48 w-14 items-center justify-center rounded-l-md border-l-4 border-violet-100/50 bg-gradient-to-b from-violet-400 to-indigo-700">
                        <span class="book-title text-[10px] font-bold tracking-widest text-violet-50">SENI BERPIKIR</span>
                    </div>
                    <div class="book mb-1 flex h-40 w-12 items-center justify-center rounded-l-md border-l-4 border-sky-100/50 bg-gradient-to-b from-sky-300 to-blue-700">
                        <span class="book-title text-[9px] font-bold tracking-widest text-sky-50">LANGIT UTARA</span>
                    </div>
                    <div class="book flex h-36 w-12 items-center justify-center rounded-l-md border-l-4 border-lime-100/50 bg-gradient-to-b from-lime-300 to-emerald-700">
                        <span class="book-title text-[10px] font-bold tracking-widest text-lime-50">TUMBUH</span>
                    </div>
                </div>
                <div class="shelf h-5 rounded-sm bg-gradient-to-b from-[#9b6846] to-[#543b32]"></div>
                <div class="mx-6 h-5 rounded-b-md bg-[#543b32]"></div>
            </div>

            <p class="text-xs text-slate-400">© <?= date('Y'); ?> Datacoding · Temukan cerita berikutnya.</p>
        </section>

        <section class="flex min-h-screen items-center justify-center px-5 py-10 sm:px-8 lg:bg-[#f7f5f0]">
            <div class="w-full max-w-md">
                <a href="/Latiansql/" class="mb-8 flex items-center justify-center gap-2 lg:hidden">
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-amber-300 text-lg font-bold text-slate-900">D</span>
                    <span class="font-bold tracking-wide text-white">Datacoding</span>
                </a>

                <div class="rounded-3xl border border-white/60 bg-white p-7 shadow-2xl shadow-slate-950/10 sm:p-10">
                    <div class="mb-8">
                        <p class="text-sm font-bold text-indigo-600">Selamat datang kembali</p>
                        <h2 class="display-font mt-2 text-3xl font-bold text-slate-900">Masuk ke akun</h2>
                        <p class="mt-2 text-sm leading-6 text-slate-500">Gunakan email terdaftar untuk melanjutkan.</p>
                    </div>

                    <?php if ($error): ?>
                        <div role="alert" class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" class="space-y-5">
                        <input type="hidden" name="csrf_token"
                               value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <div>
                            <label for="email" class="mb-2 block text-sm font-semibold text-slate-700">Email</label>
                            <input id="email" name="email" type="email" maxlength="50" required autocomplete="email"
                                   placeholder="nama@email.com"
                                   value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
                                   class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-400 focus:bg-white focus:ring-4 focus:ring-indigo-100">
                        </div>
                        <div>
                            <label for="password" class="mb-2 block text-sm font-semibold text-slate-700">Password</label>
                            <input id="password" name="password" type="password" required autocomplete="current-password"
                                   placeholder="Masukkan password"
                                   class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-400 focus:bg-white focus:ring-4 focus:ring-indigo-100">
                        </div>
                        <button type="submit"
                                class="w-full rounded-xl bg-indigo-600 px-5 py-3.5 text-sm font-bold text-white shadow-lg shadow-indigo-200 transition hover:-translate-y-0.5 hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-200">
                            Masuk
                        </button>
                    </form>

                    <p class="mt-7 text-center text-xs leading-5 text-slate-400">Akses hanya untuk pengguna yang sudah terdaftar.</p>
                </div>
                <p class="mt-6 text-center text-xs text-slate-400 lg:text-slate-500">Perpustakaan digital Datacoding</p>
            </div>
        </section>
    </main>
</body>
</html>
