<?php
session_start();
require_once 'koneksi.php';

// Jika sudah login, langsung arahkan sesuai role
if (isset($_SESSION['user_id'])) {
    if (($_SESSION['role'] ?? '') === 'admin') {
        header("Location: admin.php");
    } else {
        header("Location: index.php");
    }
    exit;
}

$error = '';
$success = '';
$activeTab = (isset($_GET['tab']) && $_GET['tab'] === 'register') ? 'register' : 'login';
$loginUsername = '';
$regNama = '';
$regUsername = '';

if (isset($_GET['registered']) && $_GET['registered'] == '1') {
    $success = 'Pendaftaran berhasil! Silakan masuk menggunakan akun baru Anda.';
    $activeTab = 'login';
    $loginUsername = trim($_GET['u'] ?? '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'login';

    // === PROSES LOGIN ===
    if ($action === 'login') {
        $activeTab = 'login';
        $loginUsername = trim($_POST['username'] ?? '');
        $passRaw       = trim($_POST['password'] ?? '');

        if ($loginUsername === '' || $passRaw === '') {
            $error = 'Username dan Password wajib diisi!';
        } else {
            $stmt = $conn->prepare("SELECT id, username, nama_lengkap, password, role FROM users WHERE username = ? LIMIT 1");
            $stmt->bind_param("s", $loginUsername);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($row = $result->fetch_assoc()) {
                // Mendukung password_hash (akun daftar baru) & md5 (akun demo lama: admin/juan)
                $isPasswordValid = password_verify($passRaw, $row['password'])
                    || md5($passRaw) === $row['password'];

                if ($isPasswordValid) {
                    $_SESSION['user_id']      = $row['id'];
                    $_SESSION['username']     = $row['username'];
                    $_SESSION['nama_lengkap'] = $row['nama_lengkap'];
                    $_SESSION['role']         = $row['role'];

                    $stmt->close();

                    if ($row['role'] === 'admin') {
                        header("Location: admin.php");
                    } else {
                        header("Location: index.php");
                    }
                    exit;
                } else {
                    $error = 'Username atau Password salah!';
                }
            } else {
                $error = 'Username belum terdaftar. Silakan daftar di tab Daftar Akun.';
            }
            $stmt->close();
        }
    }

    // === PROSES DAFTAR (REGISTER) ===
    elseif ($action === 'register') {
        $activeTab   = 'register';
        $regNama     = trim($_POST['nama_lengkap'] ?? '');
        $regUsername = trim($_POST['username'] ?? '');
        $regPass     = trim($_POST['password'] ?? '');
        $regConfirm  = trim($_POST['confirm_password'] ?? '');

        if ($regNama === '' || $regUsername === '' || $regPass === '' || $regConfirm === '') {
            $error = 'Semua kolom pendaftaran wajib diisi!';
        } elseif (strlen($regUsername) < 3) {
            $error = 'Username minimal 3 karakter.';
        } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $regUsername)) {
            $error = 'Username hanya boleh berisi huruf, angka, dan garis bawah (_).';
        } elseif (strlen($regPass) < 4) {
            $error = 'Password minimal 4 karakter.';
        } elseif ($regPass !== $regConfirm) {
            $error = 'Konfirmasi password tidak cocok!';
        } else {
            // Cek apakah username sudah terdaftar
            $checkStmt = $conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
            $checkStmt->bind_param("s", $regUsername);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();

            if ($checkResult->num_rows > 0) {
                $error = 'Username sudah dipakai. Silakan pilih username lain.';
            } else {
                $hashedPass = password_hash($regPass, PASSWORD_DEFAULT);
                $role = 'user';

                $insertStmt = $conn->prepare("INSERT INTO users (username, nama_lengkap, password, role) VALUES (?, ?, ?, ?)");
                $insertStmt->bind_param("ssss", $regUsername, $regNama, $hashedPass, $role);

                if ($insertStmt->execute()) {
                    $insertStmt->close();
                    $checkStmt->close();
                    header("Location: login.php?registered=1&u=" . urlencode($regUsername));
                    exit;
                } else {
                    $error = 'Gagal menyimpan akun. Silakan coba lagi.';
                }
                $insertStmt->close();
            }
            $checkStmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | OPTIKDAYS</title>
    <script>
        if (localStorage.getItem('theme') === 'dark') {
            document.documentElement.classList.add('dark');
        }
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { darkMode: 'class' }</script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Montserrat:wght@700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="bg-gray-50 text-neutral-900 dark:bg-neutral-950 dark:text-neutral-100 min-h-screen flex items-center justify-center p-4 transition-colors">

    <div class="max-w-md w-full bg-white dark:bg-neutral-900 border border-gray-200 dark:border-neutral-800 p-8 shadow-xl">
        <div class="text-center mb-6">
            <a href="index.php" class="font-heading text-2xl font-bold tracking-widest">OPTIKDAYS</a>
            <p id="authSubtitle" class="text-xs text-gray-500 dark:text-neutral-400 mt-2">
                <?= $activeTab === 'register'
                    ? 'Buat akun pembeli baru untuk memesan kacamata'
                    : 'Silakan login untuk membeli produk atau masuk ke dashboard admin' ?>
            </p>
        </div>

        <!-- Tab Switcher Masuk / Daftar Akun -->
        <div class="grid grid-cols-2 border border-gray-200 dark:border-neutral-700 mb-6">
            <button type="button" id="tabLogin" onclick="switchAuthTab('login')"
                    class="py-2.5 text-xs font-bold uppercase tracking-wider transition <?= $activeTab === 'login' ? 'bg-black text-white dark:bg-white dark:text-black' : 'text-gray-500 dark:text-neutral-400 hover:text-black dark:hover:text-white' ?>">
                Masuk
            </button>
            <button type="button" id="tabRegister" onclick="switchAuthTab('register')"
                    class="py-2.5 text-xs font-bold uppercase tracking-wider transition <?= $activeTab === 'register' ? 'bg-black text-white dark:bg-white dark:text-black' : 'text-gray-500 dark:text-neutral-400 hover:text-black dark:hover:text-white' ?>">
                Daftar Akun
            </button>
        </div>

        <?php if ($success): ?>
            <div id="alertBox" class="bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-300 dark:border-emerald-800 text-emerald-700 dark:text-emerald-400 text-xs p-3 mb-5 text-center">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div id="alertBox" class="bg-red-50 dark:bg-red-950/50 border border-red-300 dark:border-red-800 text-red-600 dark:text-red-400 text-xs p-3 mb-5 text-center">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- Form Login -->
        <form id="formLogin" method="POST" action="login.php" class="space-y-5 <?= $activeTab === 'login' ? '' : 'hidden' ?>">
            <input type="hidden" name="action" value="login">

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider mb-2">Username</label>
                <input type="text" name="username" required placeholder="Masukkan username"
                       value="<?= htmlspecialchars($loginUsername) ?>"
                       class="w-full px-3.5 py-2.5 text-sm border border-gray-300 dark:border-neutral-700 bg-transparent focus:outline-none focus:border-black dark:focus:border-white">
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider mb-2">Password</label>
                <input type="password" name="password" required placeholder="Masukkan password"
                       class="w-full px-3.5 py-2.5 text-sm border border-gray-300 dark:border-neutral-700 bg-transparent focus:outline-none focus:border-black dark:focus:border-white">
            </div>

            <button type="submit" class="w-full bg-black text-white dark:bg-white dark:text-black text-xs font-bold uppercase tracking-widest py-3 hover:opacity-80 transition">
                Masuk Sekarang
            </button>

            <p class="text-center text-xs text-gray-500 dark:text-neutral-400">
                User baru?
                <button type="button" onclick="switchAuthTab('register')" class="font-semibold text-black dark:text-white underline hover:opacity-75">
                    Daftar akun di sini
                </button>
            </p>
        </form>

        <!-- Form Daftar Akun Baru -->
        <form id="formRegister" method="POST" action="login.php" class="space-y-4 <?= $activeTab === 'register' ? '' : 'hidden' ?>">
            <input type="hidden" name="action" value="register">

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider mb-1.5">Nama Lengkap</label>
                <input type="text" name="nama_lengkap" required placeholder="Masukkan nama lengkap"
                       value="<?= htmlspecialchars($regNama) ?>"
                       class="w-full px-3.5 py-2.5 text-sm border border-gray-300 dark:border-neutral-700 bg-transparent focus:outline-none focus:border-black dark:focus:border-white">
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider mb-1.5">Username</label>
                <input type="text" name="username" required placeholder="Contoh: budi_s"
                       value="<?= htmlspecialchars($regUsername) ?>"
                       class="w-full px-3.5 py-2.5 text-sm border border-gray-300 dark:border-neutral-700 bg-transparent focus:outline-none focus:border-black dark:focus:border-white">
                <p class="text-[11px] text-gray-400 mt-1">Minimal 3 karakter (huruf, angka, atau underscore).</p>
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider mb-1.5">Password</label>
                <input type="password" name="password" required placeholder="Minimal 4 karakter"
                       class="w-full px-3.5 py-2.5 text-sm border border-gray-300 dark:border-neutral-700 bg-transparent focus:outline-none focus:border-black dark:focus:border-white">
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider mb-1.5">Konfirmasi Password</label>
                <input type="password" name="confirm_password" required placeholder="Ulangi password"
                       class="w-full px-3.5 py-2.5 text-sm border border-gray-300 dark:border-neutral-700 bg-transparent focus:outline-none focus:border-black dark:focus:border-white">
            </div>

            <button type="submit" class="w-full bg-black text-white dark:bg-white dark:text-black text-xs font-bold uppercase tracking-widest py-3 hover:opacity-80 transition">
                Daftar Sekarang
            </button>

            <p class="text-center text-xs text-gray-500 dark:text-neutral-400">
                Sudah punya akun?
                <button type="button" onclick="switchAuthTab('login')" class="font-semibold text-black dark:text-white underline hover:opacity-75">
                    Masuk di sini
                </button>
            </p>
        </form>

        <div class="mt-6 pt-5 border-t border-gray-100 dark:border-neutral-800 text-[11px] text-gray-500 dark:text-neutral-400 space-y-1">
            <p class="font-semibold text-gray-700 dark:text-neutral-300">Akun Demo (Database):</p>
            <p>• Admin: <code class="bg-gray-100 dark:bg-neutral-800 px-1.5 py-0.5">admin</code> | Password: <code class="bg-gray-100 dark:bg-neutral-800 px-1.5 py-0.5">123</code></p>
            <p>• Pembeli: <code class="bg-gray-100 dark:bg-neutral-800 px-1.5 py-0.5">juan</code> | Password: <code class="bg-gray-100 dark:bg-neutral-800 px-1.5 py-0.5">123</code></p>
        </div>

        <div class="mt-6 text-center">
            <a href="index.php" class="text-xs text-gray-500 hover:underline">&larr; Kembali ke Katalog Kacamata</a>
        </div>
    </div>

    <script>
        function switchAuthTab(tab) {
            const formLogin    = document.getElementById('formLogin');
            const formRegister = document.getElementById('formRegister');
            const tabLogin     = document.getElementById('tabLogin');
            const tabRegister  = document.getElementById('tabRegister');
            const subtitle     = document.getElementById('authSubtitle');
            const alertBox     = document.getElementById('alertBox');

            const activeClasses   = ['bg-black', 'text-white', 'dark:bg-white', 'dark:text-black'];
            const inactiveClasses = ['text-gray-500', 'dark:text-neutral-400', 'hover:text-black', 'dark:hover:text-white'];

            if (alertBox) alertBox.classList.add('hidden');

            if (tab === 'register') {
                formLogin.classList.add('hidden');
                formRegister.classList.remove('hidden');
                tabRegister.classList.add(...activeClasses);
                tabRegister.classList.remove(...inactiveClasses);
                tabLogin.classList.remove(...activeClasses);
                tabLogin.classList.add(...inactiveClasses);
                subtitle.textContent = 'Buat akun pembeli baru untuk memesan kacamata';
            } else {
                formRegister.classList.add('hidden');
                formLogin.classList.remove('hidden');
                tabLogin.classList.add(...activeClasses);
                tabLogin.classList.remove(...inactiveClasses);
                tabRegister.classList.remove(...activeClasses);
                tabRegister.classList.add(...inactiveClasses);
                subtitle.textContent = 'Silakan login untuk membeli produk atau masuk ke dashboard admin';
            }
        }
    </script>
    <script src="script.js"></script>
</body>
</html>