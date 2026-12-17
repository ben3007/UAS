<?php
/**
 * File admin.php
 * Halaman khusus Administrator (Proteksi Session Role = 'admin')
 * Berisi fitur CRUD (Create, Read, Update, Delete) produk kacamata
 * dengan upload file gambar langsung ke folder image/,
 * serta daftar pesanan pembeli.
 */
session_start();
require_once 'koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

$notif = '';
$error = '';
$id    = 0;

/**
 * Menghapus file gambar hasil upload produk (hanya file lokal berawalan image/produk_)
 * agar URL eksternal atau foto slider model tidak ikut terhapus.
 */
function hapusFileProdukLokal($path) {
    if (is_string($path) && strpos($path, 'image/produk_') === 0) {
        $fullPath = __DIR__ . '/image/' . basename($path);
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}

// 1. PROSES HAPUS PRODUK (DELETE)
if (isset($_GET['delete'])) {
    $idDelete = intval($_GET['delete']);

    // Ambil path gambar lama sebelum data dihapus
    $stmtImg = $conn->prepare("SELECT image_url FROM products WHERE id = ?");
    $stmtImg->bind_param("i", $idDelete);
    $stmtImg->execute();
    $oldData = $stmtImg->get_result()->fetch_assoc();
    $stmtImg->close();

    $stmt = $conn->prepare("DELETE FROM products WHERE id = ?");
    $stmt->bind_param("i", $idDelete);
    if ($stmt->execute()) {
        if ($oldData) {
            hapusFileProdukLokal($oldData['image_url']);
        }
        $notif = "Produk berhasil dihapus!";
    } else {
        $error = "Gagal menghapus produk.";
    }
    $stmt->close();
}

// 2. PROSES TAMBAH ATAU UPDATE PRODUK (CREATE & UPDATE)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $error = "Ukuran file gambar melebihi batas maksimal server.";
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id          = intval($_POST['id'] ?? 0);
    $sku         = trim($_POST['sku'] ?? '');
    $name        = trim($_POST['name'] ?? '');
    $series      = trim($_POST['series'] ?? '');
    $category    = trim($_POST['category'] ?? '');
    $rank        = intval($_POST['rank_position'] ?? 1);
    $price       = floatval($_POST['price'] ?? 0);
    $colorCode   = trim($_POST['color_code'] ?? '#222222');
    $colorName   = trim($_POST['color_name'] ?? '');
    $frameShape  = trim($_POST['frame_shape'] ?? '');
    $material    = trim($_POST['material'] ?? '');
    $weight      = floatval($_POST['weight_grams'] ?? 0);
    $description = trim($_POST['description'] ?? '');

    // Jika sedang edit, ambil path gambar lama dari database
    $oldImageUrl     = '';
    $newUploadedPath = '';
    if ($id > 0) {
        $stmtOld = $conn->prepare("SELECT image_url FROM products WHERE id = ?");
        $stmtOld->bind_param("i", $id);
        $stmtOld->execute();
        $oldRow = $stmtOld->get_result()->fetch_assoc();
        $stmtOld->close();
        $oldImageUrl = $oldRow['image_url'] ?? '';
    }
    $imageUrl = $oldImageUrl;

    // Proses upload file gambar dari komputer jika admin memilih file
    if (isset($_FILES['image_file']) && $_FILES['image_file']['error'] !== UPLOAD_ERR_NO_FILE) {
        $fileError = $_FILES['image_file']['error'];

        if ($fileError !== UPLOAD_ERR_OK) {
            if ($fileError === UPLOAD_ERR_INI_SIZE || $fileError === UPLOAD_ERR_FORM_SIZE) {
                $error = "Ukuran gambar terlalu besar! Gunakan file maksimal 5 MB.";
            } else {
                $error = "Terjadi kesalahan saat mengupload gambar. Silakan coba lagi.";
            }
        } elseif ($_FILES['image_file']['size'] > 5 * 1024 * 1024) {
            $error = "Ukuran gambar maksimal 5 MB!";
        } else {
            $tmpName      = $_FILES['image_file']['tmp_name'];
            $originalName = $_FILES['image_file']['name'];
            $ext          = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            $allowedExts  = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedTypes = [
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_PNG  => 'png',
                IMAGETYPE_GIF  => 'gif',
                IMAGETYPE_WEBP => 'webp',
            ];

            $imgInfo = @getimagesize($tmpName);

            if ($imgInfo === false || !isset($allowedTypes[$imgInfo[2]]) || !in_array($ext, $allowedExts, true)) {
                $error = "Format file tidak valid! Gunakan gambar JPG, JPEG, PNG, GIF, atau WEBP.";
            } else {
                $uploadDir = __DIR__ . '/image/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }

                $safeExt  = $allowedTypes[$imgInfo[2]];
                $fileName = 'produk_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $safeExt;
                $destPath = $uploadDir . $fileName;

                if (move_uploaded_file($tmpName, $destPath)) {
                    $newUploadedPath = 'image/' . $fileName;
                    $imageUrl        = $newUploadedPath;
                } else {
                    $error = "Gagal menyimpan file ke folder image/. Pastikan folder memiliki izin tulis.";
                }
            }
        }
    }

    // Produk baru wajib menyertakan file gambar
    if ($error === '' && $id === 0 && $imageUrl === '') {
        $error = "Gambar produk wajib dipilih dari komputer Anda!";
    }

    // Simpan ke database jika tidak ada error
    if ($error === '') {
        if ($id > 0) {
            $stmt = $conn->prepare("UPDATE products SET sku=?, name=?, series=?, category=?, rank_position=?, price=?, color_code=?, color_name=?, frame_shape=?, material=?, weight_grams=?, image_url=?, description=? WHERE id=?");
            $stmt->bind_param("ssssidssssdssi", $sku, $name, $series, $category, $rank, $price, $colorCode, $colorName, $frameShape, $material, $weight, $imageUrl, $description, $id);
            if ($stmt->execute()) {
                if ($newUploadedPath !== '' && $oldImageUrl !== $newUploadedPath) {
                    hapusFileProdukLokal($oldImageUrl);
                }
                $notif = "Data produk berhasil diperbarui!";
            } else {
                if ($newUploadedPath !== '') {
                    hapusFileProdukLokal($newUploadedPath);
                }
                $error = "Gagal memperbarui produk: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $stmt = $conn->prepare("INSERT INTO products (sku, name, series, category, rank_position, price, color_code, color_name, frame_shape, material, weight_grams, image_url, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssidssssdss", $sku, $name, $series, $category, $rank, $price, $colorCode, $colorName, $frameShape, $material, $weight, $imageUrl, $description);
            if ($stmt->execute()) {
                $notif = "Produk kacamata baru berhasil ditambahkan!";
            } else {
                if ($newUploadedPath !== '') {
                    hapusFileProdukLokal($newUploadedPath);
                }
                $error = "Gagal menambahkan produk: " . $stmt->error;
            }
            $stmt->close();
        }
    }
}

$editData = null;
$editId   = isset($_GET['edit']) ? intval($_GET['edit']) : (($error !== '' && $id > 0) ? $id : 0);
if ($editId > 0) {
    $stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();
    $editData = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$products = $conn->query("SELECT * FROM products ORDER BY rank_position ASC, id ASC")->fetch_all(MYSQLI_ASSOC);

$orders = $conn->query("
    SELECT o.id, u.nama_lengkap, u.username, p.name AS product_name, p.sku, o.qty, o.total_price, o.order_date
    FROM orders o
    JOIN users u ON o.user_id = u.id
    JOIN products p ON o.product_id = p.id
    ORDER BY o.order_date DESC
")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="id" class="">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | OPTIKDAYS</title>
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
<body class="bg-gray-50 text-neutral-900 dark:bg-neutral-950 dark:text-neutral-100 min-h-screen transition-colors">

    <header class="bg-white dark:bg-neutral-900 border-b border-gray-200 dark:border-neutral-800 sticky top-0 z-30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <a href="index.php" class="font-heading text-xl font-bold tracking-widest">OPTIKDAYS</a>
                <span class="bg-amber-500 text-black text-[10px] font-bold px-2 py-0.5 uppercase tracking-wider">Admin Panel</span>
            </div>

            <div class="flex items-center gap-3">
                <!-- Minimalist Theme Toggle (1 ikon monokrom mengikuti mode aktif) -->
                <div class="flex items-center">
                    <button id="btnDark" type="button" title="Aktifkan Dark Mode" aria-label="Aktifkan Dark Mode"
                            class="inline-flex dark:hidden items-center justify-center w-8 h-8 rounded-full border border-neutral-200 !bg-transparent !text-neutral-500 !opacity-100 hover:!bg-neutral-100 hover:!text-neutral-900 hover:border-neutral-300 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z"></path>
                        </svg>
                    </button>
                    <button id="btnLight" type="button" title="Aktifkan Light Mode" aria-label="Aktifkan Light Mode"
                            class="hidden dark:inline-flex items-center justify-center w-8 h-8 rounded-full border border-neutral-800 !bg-transparent !text-neutral-400 !opacity-100 hover:!bg-neutral-800 hover:!text-neutral-100 hover:border-neutral-700 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m0 14v2m9-9h-2M5 12H3m15.364-6.364l-1.414 1.414M7.05 16.95l-1.414 1.414m12.728 0l-1.414-1.414M7.05 7.05L5.636 5.636M16 12a4 4 0 11-8 0 4 4 0 018 0z"></path>
                        </svg>
                    </button>
                </div>

                <a href="index.php" class="text-xs font-semibold hover:underline">Lihat Website</a>
                <a href="logout.php" class="bg-red-600 text-white text-xs font-semibold px-3 py-1.5 rounded hover:bg-red-700 transition">Logout</a>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-10">

        <?php if ($notif): ?>
            <div class="bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-300 dark:border-emerald-700 text-emerald-700 dark:text-emerald-300 px-4 py-3 text-xs font-semibold">
                <?= htmlspecialchars($notif) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="bg-red-50 dark:bg-red-950/60 border border-red-300 dark:border-red-700 text-red-700 dark:text-red-300 px-4 py-3 text-xs font-semibold">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- SECTION 1: FORM TAMBAH / EDIT PRODUK (CRUD) -->
        <section class="bg-white dark:bg-neutral-900 border border-gray-200 dark:border-neutral-800 p-6 shadow-xs">
            <h2 class="font-heading text-lg font-bold uppercase mb-4">
                <?= $editData ? 'Edit Produk Kacamata' : 'Tambah Produk Kacamata Baru' ?>
            </h2>

            <form method="POST" action="admin.php" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                <input type="hidden" name="id" value="<?= $editData['id'] ?? 0 ?>">

                <div>
                    <label class="block font-semibold mb-1">Kode SKU</label>
                    <input type="text" name="sku" required value="<?= htmlspecialchars($editData['sku'] ?? '') ?>" placeholder="Contoh: AU2099T-1S"
                           class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2">
                </div>

                <div>
                    <label class="block font-semibold mb-1">Nama Model</label>
                    <input type="text" name="name" required value="<?= htmlspecialchars($editData['name'] ?? '') ?>" placeholder="Contoh: AIR Ultem Slim"
                           class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2">
                </div>

                <div>
                    <label class="block font-semibold mb-1">Seri (Series)</label>
                    <input type="text" name="series" required value="<?= htmlspecialchars($editData['series'] ?? '') ?>" placeholder="Contoh: AIR Ultem"
                           class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2">
                </div>

                <div>
                    <label class="block font-semibold mb-1">Kategori</label>
                    <select name="category" class="w-full border border-gray-300 dark:border-neutral-700 bg-white dark:bg-neutral-900 px-3 py-2">
                        <?php foreach (['Men', 'Women', 'Kids', 'Sunglasses'] as $cat): ?>
                            <option value="<?= $cat ?>" <?= ($editData['category'] ?? '') === $cat ? 'selected' : '' ?>><?= $cat ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block font-semibold mb-1">Posisi Ranking</label>
                    <input type="number" name="rank_position" required value="<?= htmlspecialchars($editData['rank_position'] ?? '1') ?>"
                           class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2">
                </div>

                <div>
                    <label class="block font-semibold mb-1">Harga (Rp)</label>
                    <input type="number" name="price" required value="<?= htmlspecialchars($editData['price'] ?? '1490000') ?>"
                           class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2">
                </div>

                <div>
                    <label class="block font-semibold mb-1">Nama Warna</label>
                    <input type="text" name="color_name" required value="<?= htmlspecialchars($editData['color_name'] ?? 'Matte Black') ?>"
                           class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2">
                </div>

                <div>
                    <label class="block font-semibold mb-1">Kode Warna (Hex)</label>
                    <input type="color" name="color_code" value="<?= htmlspecialchars($editData['color_code'] ?? '#222222') ?>"
                           class="w-full h-9 border border-gray-300 dark:border-neutral-700 bg-transparent px-1 py-1">
                </div>

                <div>
                    <label class="block font-semibold mb-1">Bentuk Bingkai</label>
                    <input type="text" name="frame_shape" required value="<?= htmlspecialchars($editData['frame_shape'] ?? 'Boston') ?>"
                           class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2">
                </div>

                <div class="md:col-span-2">
                    <label class="block font-semibold mb-1">Material</label>
                    <input type="text" name="material" required value="<?= htmlspecialchars($editData['material'] ?? 'Ultem Resin') ?>"
                           class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2">
                </div>

                <div>
                    <label class="block font-semibold mb-1">Berat (Gram)</label>
                    <input type="number" step="0.1" name="weight_grams" required value="<?= htmlspecialchars($editData['weight_grams'] ?? '9.5') ?>"
                           class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2">
                </div>

                <div class="md:col-span-3">
                    <label class="block font-semibold mb-1">Gambar Produk (Upload dari Komputer)</label>
                    <div class="flex flex-col sm:flex-row sm:items-center gap-4 border border-gray-300 dark:border-neutral-700 p-3">
                        <div class="flex-1">
                            <input type="file" name="image_file" id="imageFileInput"
                                   accept="image/jpeg,image/png,image/webp,image/gif"
                                   <?= $editData ? '' : 'required' ?>
                                   class="w-full text-xs file:mr-3 file:py-1.5 file:px-3 file:border-0 file:text-xs file:font-semibold file:bg-black file:text-white dark:file:bg-white dark:file:text-black file:cursor-pointer hover:file:opacity-80">
                            <p id="previewLabel" class="text-[11px] text-gray-500 dark:text-neutral-400 mt-1.5">
                                <?= $editData
                                    ? 'Kosongkan jika tidak ingin mengganti gambar saat ini. Format: JPG, PNG, WEBP, GIF (maks. 5 MB).'
                                    : 'Format: JPG, PNG, WEBP, atau GIF (maks. 5 MB). Otomatis tersimpan di folder image/.' ?>
                            </p>
                        </div>
                        <div class="shrink-0">
                            <img id="imagePreview"
                                 src="<?= htmlspecialchars($editData['image_url'] ?? '') ?>"
                                 alt="Preview Gambar"
                                 class="w-28 h-20 object-cover border border-gray-200 dark:border-neutral-700 bg-gray-100 dark:bg-neutral-800 <?= !empty($editData['image_url']) ? '' : 'hidden' ?>">
                        </div>
                    </div>
                </div>

                <div class="md:col-span-3">
                    <label class="block font-semibold mb-1">Deskripsi Produk</label>
                    <textarea name="description" rows="2" class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2"><?= htmlspecialchars($editData['description'] ?? '') ?></textarea>
                </div>

                <div class="md:col-span-3 flex gap-2">
                    <button type="submit" class="bg-black text-white dark:bg-white dark:text-black font-bold uppercase tracking-wider px-6 py-2.5 hover:opacity-80 transition">
                        <?= $editData ? 'Update Produk' : 'Simpan Produk' ?>
                    </button>
                    <?php if ($editData): ?>
                        <a href="admin.php" class="border border-gray-300 dark:border-neutral-700 font-semibold uppercase tracking-wider px-5 py-2.5">Batal</a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <!-- SECTION 2: TABEL DAFTAR PRODUK KACAMATA -->
        <section class="bg-white dark:bg-neutral-900 border border-gray-200 dark:border-neutral-800 p-6 shadow-xs overflow-x-auto">
            <h2 class="font-heading text-lg font-bold uppercase mb-4">Daftar Produk Ranking</h2>
            <table class="w-full text-xs text-left border-collapse">
                <thead>
                    <tr class="border-b border-gray-200 dark:border-neutral-800 text-gray-500 uppercase">
                        <th class="py-3 px-2">Rank</th>
                        <th class="py-3 px-2">Gambar</th>
                        <th class="py-3 px-2">SKU</th>
                        <th class="py-3 px-2">Nama Produk</th>
                        <th class="py-3 px-2">Kategori</th>
                        <th class="py-3 px-2">Harga</th>
                        <th class="py-3 px-2 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-neutral-800">
                    <?php foreach ($products as $p): ?>
                    <tr class="hover:bg-gray-50 dark:hover:bg-neutral-800/50">
                        <td class="py-3 px-2 font-bold">#<?= $p['rank_position'] ?></td>
                        <td class="py-3 px-2">
                            <img src="<?= htmlspecialchars($p['image_url']) ?>"
                                 alt="<?= htmlspecialchars($p['name']) ?>"
                                 class="w-14 h-10 object-cover border border-gray-200 dark:border-neutral-700 bg-gray-100 dark:bg-neutral-800">
                        </td>
                        <td class="py-3 px-2 font-mono"><?= htmlspecialchars($p['sku']) ?></td>
                        <td class="py-3 px-2 font-semibold"><?= htmlspecialchars($p['name']) ?></td>
                        <td class="py-3 px-2"><?= htmlspecialchars($p['category']) ?></td>
                        <td class="py-3 px-2"><?= formatRupiah($p['price']) ?></td>
                        <td class="py-3 px-2 text-right space-x-2">
                            <a href="admin.php?edit=<?= $p['id'] ?>" class="text-blue-600 dark:text-blue-400 font-semibold hover:underline">Edit</a>
                            <a href="admin.php?delete=<?= $p['id'] ?>" class="text-red-600 dark:text-red-400 font-semibold hover:underline">Hapus</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <!-- SECTION 3: TABEL RIWAYAT PEMBELIAN PELANGGAN -->
        <section class="bg-white dark:bg-neutral-900 border border-gray-200 dark:border-neutral-800 p-6 shadow-xs overflow-x-auto">
            <h2 class="font-heading text-lg font-bold uppercase mb-4">Riwayat Pesanan Pembeli</h2>
            <?php if (empty($orders)): ?>
                <p class="text-xs text-gray-500">Belum ada transaksi pembelian dari user.</p>
            <?php else: ?>
                <table class="w-full text-xs text-left border-collapse">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-neutral-800 text-gray-500 uppercase">
                            <th class="py-3 px-2">ID Order</th>
                            <th class="py-3 px-2">Pembeli</th>
                            <th class="py-3 px-2">Produk</th>
                            <th class="py-3 px-2">Qty</th>
                            <th class="py-3 px-2">Total Harga</th>
                            <th class="py-3 px-2">Tanggal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-neutral-800">
                        <?php foreach ($orders as $o): ?>
                        <tr>
                            <td class="py-3 px-2 font-mono">#ORD-<?= $o['id'] ?></td>
                            <td class="py-3 px-2 font-semibold"><?= htmlspecialchars($o['nama_lengkap']) ?> (<?= htmlspecialchars($o['username']) ?>)</td>
                            <td class="py-3 px-2"><?= htmlspecialchars($o['product_name']) ?> <span class="text-gray-400">(<?= $o['sku'] ?>)</span></td>
                            <td class="py-3 px-2"><?= $o['qty'] ?></td>
                            <td class="py-3 px-2 font-bold"><?= formatRupiah($o['total_price']) ?></td>
                            <td class="py-3 px-2 text-gray-500"><?= $o['order_date'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

    </main>

    <script>
        // Preview gambar langsung sebelum disimpan
        const imageFileInput = document.getElementById('imageFileInput');
        const imagePreview   = document.getElementById('imagePreview');
        const previewLabel   = document.getElementById('previewLabel');

        if (imageFileInput && imagePreview) {
            imageFileInput.addEventListener('change', function () {
                const file = this.files[0];
                if (file && file.type.startsWith('image/')) {
                    const reader = new FileReader();
                    reader.onload = function (e) {
                        imagePreview.src = e.target.result;
                        imagePreview.classList.remove('hidden');
                        if (previewLabel) {
                            previewLabel.textContent = 'Preview gambar dipilih: ' + file.name;
                        }
                    };
                    reader.readAsDataURL(file);
                }
            });
        }
    </script>
    <script src="script.js"></script>
</body>
</html>